<?php

namespace App\Ai\Queue;

use App\Ai\AiFailureLogger;
use App\Ai\Exceptions\AiQueueTimeoutException;
use Closure;
use Generator;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Sleep;
use Throwable;

/**
 * File d'attente des questions envoyées au modèle. Avec OLLAMA_NUM_PARALLEL=1, Ollama met
 * lui-même les questions en attente, mais son attente est muette et compte dans le délai de
 * 150 s du modèle. Cette file, en base de données, sert les questions une par une dans
 * l'ordre d'arrivée, donne la position de chacune, et refuse tout de suite quand elle est
 * pleine : chaque personne qui attend occupe un processus PHP-FPM (6 sur la VM).
 *
 * Usage : `$queue->run(fn () => $generator->stream(...), $user->id, onWaiting: fn (int $position) => …)`,
 * qui enchaîne `enter()`, `awaitTurn()` et `release()`. Position 1 = la question est en cours ;
 * 2 = une question la précède. Détail et mesures : docs/ai.md § 4.
 *
 * Un ticket abandonné (processus mort) expire seul : 10 s sans signe de vie s'il attend, délai
 * du modèle + 10 s s'il a commencé sans texte reçu (`touch()` le prolonge), 60 s après le
 * dernier morceau une fois le texte arrivé (`streaming_at`) : un processus tué au milieu
 * d'une réponse ne bloque pas la file de tout le monde jusqu'au délai du modèle. Aucun texte
 * n'est stocké.
 */
final readonly class GenerationQueue
{
    private const int MICROSECONDS_PER_MILLISECOND = 1000;

    private const int ENTER_LOCK_SECONDS = 10;

    private const int ENTER_LOCK_WAIT_SECONDS = 3;

    private const string TABLE = 'ai_queue_tickets';

    private const string ENTER_LOCK = 'ai-queue:enter';

    /**
     * Drapeau de vidage (ai:drain), dans le cache partagé par la console et PHP-FPM.
     */
    private const string DRAINING_KEY = 'ai-queue:draining';

    /**
     * Le drapeau de vidage s'efface seul après l'attente demandée + cette marge, même si le
     * déploiement s'arrête avant de rouvrir la file.
     */
    public const int DRAIN_FLAG_MARGIN_SECONDS = 120;

    public function __construct(
        private int $maxWaiting,
        private int $maxWaitSeconds,
        private int $pollMilliseconds,
        private int $staleSeconds,
        private int $generationSeconds,
        private ?AiFailureLogger $logger = null,
        private string $model = '',
        private int $streamingStaleSeconds = 60,
    ) {}

    public static function fromConfig(): self
    {
        return new self(
            maxWaiting: max(1, (int) config('ai.queue.max_waiting', 2)),
            maxWaitSeconds: max(1, (int) config('ai.queue.max_wait_seconds', 90)),
            pollMilliseconds: max(1, (int) config('ai.queue.poll_ms', 1000)),
            staleSeconds: max(1, (int) config('ai.queue.stale_seconds', 10)),
            generationSeconds: max(1, (int) config('ai.llm.timeout', 150)),
            logger: new AiFailureLogger,
            model: (string) config('ai.llm.model'),
            streamingStaleSeconds: max(1, (int) config('ai.queue.streaming_stale_seconds', 60)),
        );
    }

    /**
     * Prend une place à la fin de la file.
     *
     * @throws AiQueueTimeoutException si la file est pleine
     */
    public function enter(?int $userId = null): GenerationTicket
    {
        $startedAt = hrtime(true);

        try {
            return Cache::lock(self::ENTER_LOCK, self::ENTER_LOCK_SECONDS)
                ->block(self::ENTER_LOCK_WAIT_SECONDS, fn (): GenerationTicket => $this->createTicket($userId));
        } catch (LockTimeoutException) {
            $this->refuse(AiQueueTimeoutException::lockContended(), $startedAt);
        } catch (AiQueueTimeoutException $exception) {
            $this->refuse($exception, $startedAt);
        }
    }

    /**
     * Attend son tour. Appelle `$onWaiting($position)` à chaque vérification tant qu'une
     * autre question passe avant ; abandonne (et quitte la file) après `max_wait_seconds`.
     *
     * @param  (Closure(int): void)|null  $onWaiting
     *
     * @throws AiQueueTimeoutException si l'attente est trop longue
     */
    public function awaitTurn(GenerationTicket $ticket, ?Closure $onWaiting = null): void
    {
        $startedAt = hrtime(true);
        $deadline = now()->addSeconds($this->maxWaitSeconds);

        while (true) {
            $position = $this->position($ticket);

            if ($position === 1) {
                if (! $this->start($ticket)) {
                    $this->refuse(AiQueueTimeoutException::lostPlace(), $startedAt);
                }

                return;
            }

            if (now()->greaterThanOrEqualTo($deadline)) {
                $this->release($ticket);

                $this->refuse(AiQueueTimeoutException::waitedTooLong($this->maxWaitSeconds), $startedAt);
            }

            if (! $this->touch($ticket)) {
                $this->refuse(AiQueueTimeoutException::lostPlace(), $startedAt);
            }

            $onWaiting?->__invoke($position);
            Sleep::usleep($this->pollMilliseconds * self::MICROSECONDS_PER_MILLISECOND);
        }
    }

    /**
     * Photographie de la file, en lecture seule (aucun ticket n'est pris ni supprimé) :
     * questions en cours de génération et questions qui attendent leur tour. Les tickets
     * abandonnés (expirés) ne comptent pas.
     *
     * @return array{running: int, waiting: int}
     */
    public function snapshot(): array
    {
        // Une seule requête : deux requêtes séparées pourraient se croiser avec la fin d'un ticket.
        $counts = $this->liveTickets()->selectRaw('COUNT(*) AS total, COALESCE(SUM(started_at IS NOT NULL), 0) AS running')->first();
        $total = (int) ($counts->total ?? 0);
        $running = (int) ($counts->running ?? 0);

        return ['running' => $running, 'waiting' => $total - $running];
    }

    /**
     * La place dans la file : 1 = en cours (ou prochaine, si personne ne passe avant).
     */
    public function position(GenerationTicket $ticket): int
    {
        return $this->liveTickets()->where('id', '<', $ticket->id)->count() + 1;
    }

    /**
     * Signe de vie : à appeler pendant une longue génération. Faux si le ticket n'existe plus.
     */
    public function touch(GenerationTicket $ticket): bool
    {
        $updated = DB::table(self::TABLE)->where('id', $ticket->id)->update(['heartbeat_at' => now()]);

        // MariaDB compte 0 ligne modifiée quand la valeur est identique (même seconde) : le ticket existe quand même.
        return $updated > 0 || DB::table(self::TABLE)->where('id', $ticket->id)->exists();
    }

    /**
     * Rend la place. Sans effet si elle est déjà rendue.
     */
    public function release(GenerationTicket $ticket): void
    {
        DB::table(self::TABLE)->where('id', $ticket->id)->delete();
    }

    /**
     * Prend une place, attend son tour, exécute `$callback` et rend la place, même en cas d'erreur.
     *
     * Quand le callback renvoie un flux (Generator), la place reste prise tant que le flux n'est pas
     * lu jusqu'au bout, abandonné (`break`) ou en erreur ; chaque morceau reçu est un signe de vie.
     * Un flux qu'on ne lit jamais garde sa place jusqu'à l'expiration du ticket (délai du modèle + 10 s).
     *
     * @template T
     *
     * @param  Closure(GenerationTicket): T  $callback
     * @param  (Closure(int): void)|null  $onWaiting
     * @return T
     */
    public function run(Closure $callback, ?int $userId = null, ?Closure $onWaiting = null): mixed
    {
        $ticket = $this->enter($userId);

        try {
            $this->awaitTurn($ticket, $onWaiting);
            $result = $callback($ticket);
        } catch (Throwable $exception) {
            $this->release($ticket);

            throw $exception;
        }

        if ($result instanceof Generator) {
            return $this->holdWhileReading($result, $ticket);
        }

        $this->release($ticket);

        return $result;
    }

    /**
     * @template TKey
     * @template TValue
     * @template TReturn
     *
     * @param  Generator<TKey, TValue, mixed, TReturn>  $stream
     * @return Generator<TKey, TValue, mixed, TReturn>
     */
    private function holdWhileReading(Generator $stream, GenerationTicket $ticket): Generator
    {
        $lastSignOfLife = null;

        try {
            foreach ($stream as $key => $value) {
                if ($lastSignOfLife === null) {
                    $this->markStreaming($ticket);
                    $lastSignOfLife = now()->timestamp;
                } elseif (now()->timestamp > $lastSignOfLife) {
                    $this->touch($ticket);
                    $lastSignOfLife = now()->timestamp;
                }

                yield $key => $value;
            }

            return $stream->getReturn();
        } finally {
            $this->release($ticket);
        }
    }

    /**
     * Journalise le refus (niveau warning, opération « queue ») puis le lève.
     *
     * @param  int  $startedAt  Début de la prise de place ou de l'attente, en nanosecondes (hrtime).
     *
     * @throws AiQueueTimeoutException
     */
    private function refuse(AiQueueTimeoutException $exception, int $startedAt): never
    {
        $this->logger?->failed($exception, 'queue', $this->model, $startedAt);

        throw $exception;
    }

    /**
     * Ferme la file aux nouvelles questions (déploiement), pour `$seconds` + la marge au plus.
     */
    public function startDraining(int $seconds): void
    {
        // Sous le verrou de prise de place : une question qui le tient finit d'écrire son ticket
        // avant que le drapeau soit posé, donc le premier snapshot() qui suit la voit.
        // Attente un peu plus longue que la durée de vie du verrou : un verrou resté pris par un
        // processus mort expire avant. Le drapeau est posé quoi qu'il arrive.
        $flag = fn () => Cache::put(self::DRAINING_KEY, true, max(1, $seconds) + self::DRAIN_FLAG_MARGIN_SECONDS);

        try {
            Cache::lock(self::ENTER_LOCK, self::ENTER_LOCK_SECONDS)->block(self::ENTER_LOCK_SECONDS + 1, $flag);
        } catch (LockTimeoutException) {
            $flag();
        }
    }

    public function stopDraining(): void
    {
        Cache::forget(self::DRAINING_KEY);
    }

    public function isDraining(): bool
    {
        return Cache::has(self::DRAINING_KEY);
    }

    private function createTicket(?int $userId): GenerationTicket
    {
        if ($this->isDraining()) {
            throw AiQueueTimeoutException::draining();
        }

        $this->deleteLostTickets();

        if ($this->liveTickets()->count() > $this->maxWaiting) {
            throw AiQueueTimeoutException::full($this->maxWaiting);
        }

        $id = DB::table(self::TABLE)->insertGetId([
            'user_id' => $userId,
            'created_at' => now(),
            'heartbeat_at' => now(),
        ]);

        return new GenerationTicket($id);
    }

    private function start(GenerationTicket $ticket): bool
    {
        return DB::table(self::TABLE)->where('id', $ticket->id)->update(['started_at' => now(), 'heartbeat_at' => now()]) > 0;
    }

    /**
     * Premier morceau reçu : signe de vie, et le ticket passe à l'expiration courte.
     */
    private function markStreaming(GenerationTicket $ticket): void
    {
        DB::table(self::TABLE)->where('id', $ticket->id)->update(['streaming_at' => now(), 'heartbeat_at' => now()]);
    }

    private function deleteLostTickets(): void
    {
        DB::table(self::TABLE)->where(fn (Builder $query) => $this->whereHeartbeat($query, '<'))->delete();
    }

    /**
     * Les tickets dont le processus donne encore signe de vie.
     */
    private function liveTickets(): Builder
    {
        return DB::table(self::TABLE)->where(fn (Builder $query) => $this->whereHeartbeat($query, '>='));
    }

    /**
     * Les trois états d'un ticket et leur délai sans signe de vie : `>=` pour les vivants,
     * `<` pour les perdus.
     */
    private function whereHeartbeat(Builder $query, string $operator): void
    {
        $query->where(fn (Builder $waiting) => $waiting->whereNull('started_at')->where('heartbeat_at', $operator, $this->waitingLimit()))
            ->where(fn (Builder $silent) => $silent->whereNotNull('started_at')->whereNull('streaming_at')->where('heartbeat_at', $operator, $this->startedLimit()), boolean: 'or')
            ->where(fn (Builder $streaming) => $streaming->whereNotNull('streaming_at')->where('heartbeat_at', $operator, $this->streamingLimit()), boolean: 'or');
    }

    private function waitingLimit(): string
    {
        return now()->subSeconds($this->staleSeconds)->toDateTimeString();
    }

    private function startedLimit(): string
    {
        return now()->subSeconds($this->generationSeconds + $this->staleSeconds)->toDateTimeString();
    }

    private function streamingLimit(): string
    {
        return now()->subSeconds($this->streamingStaleSeconds)->toDateTimeString();
    }
}
