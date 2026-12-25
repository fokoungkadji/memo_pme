<?php

namespace Tests\Feature\Rag\Answering;

use App\Enums\ReservationPhase;
use App\Enums\ReservationStatus;
use App\Exceptions\QuestionAlreadyInProgressException;
use App\Models\CreditReservation;
use App\Models\Document;
use App\Models\User;
use App\Services\CreditReservations;
use App\Services\Rag\Answering\AnswerContext;
use App\Services\Rag\Answering\AskQuestion;
use App\Services\Rag\Answering\Contracts\ChunkRetriever;
use App\Services\Rag\ChunkMatch;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Sleep;
use Tests\Feature\TruncatesTablesAfterEach;
use Tests\TestCase;

/**
 * Un vrai processus PHP pose une question puis est tué par SIGKILL au milieu de la réponse :
 * ni `finally` ni fonction d'arrêt ne s'exécutent. Le compte doit pouvoir reposer une question
 * dès que le dernier signe de vie a expiré (30 s pendant le texte ; sa question attend alors
 * dans la file que le ticket du processus tué expire, 60 s après son dernier morceau), et la
 * requête doit être rendue ensuite. La base est validée pour de vrai : le processus tué doit voir le compte.
 */
class ProcessKilledMidAnswerTest extends TestCase
{
    use DatabaseTruncation, TruncatesTablesAfterEach;

    private const int FIRST_WORDS_TIMEOUT_SECONDS = 30;

    private const int SIGKILL = 9;

    protected function tearDown(): void
    {
        Sleep::fake(false);

        parent::tearDown();
    }

    public function test_after_a_kill_mid_answer_a_new_question_goes_through_once_the_sign_of_life_expires(): void
    {
        $user = User::factory()->create();
        $user->forceFill(['free_requests_left' => 2, 'credits_balance' => 0])->save();
        // Un document prêt et un passage trouvé d'avance : sans eux, la question est refusée avant le modèle.
        Document::factory()->for($user)->indexed()->create();
        $this->app->instance(ChunkRetriever::class, new class implements ChunkRetriever
        {
            public function retrieve(AnswerContext $context): array
            {
                return [new ChunkMatch(1, 1, 'Note de frais', 0, 'Le plafond des repas est de 25 euros.', 0, 37, null, 0.2)];
            }
        });

        $this->killAfterFirstWords($user);

        $killed = CreditReservation::query()->sole();
        $this->assertSame(ReservationStatus::Reserved, $killed->status, 'Processus tué : rien n’a réglé la requête.');
        $this->assertNotNull(DB::table('ai_queue_tickets')->value('streaming_at'), 'Le ticket du processus tué est resté dans la file.');

        try {
            app(AskQuestion::class)->ask($user, 'Nouvelle question');
            $this->fail('Juste après l’arrêt, la question précédente compte encore comme en cours.');
        } catch (QuestionAlreadyInProgressException) {
            // attendu
        }

        // Une attente dans la file fait avancer l'horloge simulée : si le ticket du processus tué
        // bloquait encore la file, la question échouerait (attente trop longue) au lieu de rester figée.
        Sleep::fake(syncWithCarbon: true);
        $this->travel(ReservationPhase::Streaming->blockSeconds() + 1)->seconds();
        $answer = app(AskQuestion::class)->ask($user, 'Nouvelle question');

        $this->assertNotSame('', $answer->answerText, 'La nouvelle question a eu sa réponse (la file n’est plus bloquée).');
        $this->assertSame(0, $user->fresh()->free_requests_left);

        $this->travel(ReservationPhase::Streaming->abandonSeconds())->seconds();

        $this->assertSame(1, app(CreditReservations::class)->releaseStale());
        $this->assertSame(ReservationStatus::Refunded, $killed->fresh()->status);
        $this->assertSame(1, $user->fresh()->free_requests_left, 'La requête de la question tuée est rendue.');
    }

    /**
     * Lance tests/Fixtures/ask-then-hang.php, attend son premier mot, puis le tue par SIGKILL.
     */
    private function killAfterFirstWords(User $user): void
    {
        $process = proc_open(
            [PHP_BINARY, base_path('tests/Fixtures/ask-then-hang.php'), (string) $user->id],
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
        );
        $this->assertIsResource($process);

        $line = $this->readLine($pipes[1]);

        proc_terminate($process, self::SIGKILL);
        $errors = (string) stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        proc_close($process);

        $this->assertSame('FIRST_WORDS', $line, 'Le processus n’a pas reçu son premier mot : '.$errors);
    }

    /**
     * @param  resource  $stdout
     */
    private function readLine($stdout): string
    {
        $read = [$stdout];
        $write = $except = null;

        if (stream_select($read, $write, $except, self::FIRST_WORDS_TIMEOUT_SECONDS) !== 1) {
            return '';
        }

        return trim((string) fgets($stdout));
    }
}
