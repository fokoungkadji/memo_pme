<?php

namespace App\Console\Commands;

use App\Ai\AiConfiguration;
use App\Ai\AiErrorMessage;
use App\Ai\Contracts\EmbeddingGenerator;
use App\Ai\Contracts\TextGenerator;
use App\Ai\Data\ChatMessage;
use App\Ai\Data\GenerationOptions;
use App\Ai\Exceptions\AiConfigurationException;
use App\Ai\Exceptions\AiProviderException;
use App\Ai\Ollama\CircuitState;
use App\Ai\Ollama\OllamaCircuitBreaker;
use App\Ai\Ollama\OllamaClient;
use App\Ai\Ollama\OllamaLoadedModels;
use App\Ai\Queue\GenerationQueue;
use App\Ai\VectorColumnDimension;
use App\Enums\AiProvider;
use App\Services\AiPriceList;
use App\Services\Rag\IndexingStatistics;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Symfony\Component\Console\Formatter\OutputFormatter;
use Throwable;

/**
 * Diagnostic de la couche IA : configuration, colonne VECTOR, puis (sans `--quick`) une
 * mesure réelle d'un embedding court et d'une génération très courte en streaming, avec
 * l'état du disjoncteur et de la file d'attente. Une ligne OK ou KO par vérification ;
 * code de sortie 1 dès qu'une vérification échoue (utilisable par un contrôle automatique).
 *
 * Ne montre jamais de clé, d'adresse complète (seuls le schéma, l'hôte et le port),
 * de texte envoyé ou reçu, ni de corps de réponse du fournisseur. La génération ne passe pas
 * par la file : le diagnostic doit marcher même quand elle est bloquée ; si une question est en
 * cours ou en attente, la mesure est sautée (sauf `--force`) pour ne pas ralentir un utilisateur.
 */
#[Signature('ai:check {--quick : Vérifier seulement la configuration, sans appeler l’IA} {--force : Mesurer la génération même si la file est occupée}')]
#[Description('Vérifie la couche IA : configuration, colonne VECTOR, embeddings, génération, file d’attente et disjoncteur')]
class CheckAi extends Command
{
    private const int MAX_TOKENS = 8;

    private const int NANOSECONDS_PER_MILLISECOND = 1_000_000;

    private int $koCount = 0;

    private int $warningCount = 0;

    public function handle(AiConfiguration $configuration, VectorColumnDimension $vectorColumn, IndexingStatistics $indexing, AiPriceList $prices): int
    {
        $this->koCount = 0;
        $this->warningCount = 0;
        $this->newLine();

        $textProvider = $this->checkConfiguration('Configuration de la génération', 'llm', fn (): AiProvider => $configuration->textGenerationProvider());
        $embeddingsProvider = $this->checkConfiguration('Configuration des embeddings', 'embeddings', fn (): AiProvider => $configuration->embeddingsProvider());
        $this->checkVectorColumn($vectorColumn, $embeddingsProvider !== null);
        $this->checkIndexing($indexing);
        $this->checkPricing($prices);
        $this->reportIgnoredVariables();

        if (! $this->option('quick')) {
            if ($embeddingsProvider !== null) {
                $this->checkEmbeddings($embeddingsProvider);
            }

            if ($textProvider !== null) {
                $this->checkGeneration($textProvider);
            }
        }

        $this->newLine();

        if ($this->koCount > 0) {
            $this->line("<fg=red;options=bold>{$this->koCount} vérification(s) en échec.</>");

            return self::FAILURE;
        }

        if ($this->warningCount > 0) {
            $this->line("<fg=yellow;options=bold>{$this->warningCount} avertissement(s) : voir les lignes ATTN.</>");

            if (! $this->option('quick')) {
                return self::SUCCESS;
            }
        }

        $this->line($this->option('quick')
            ? '<fg=green;options=bold>Configuration valide (aucun appel à l’IA : option --quick).</>'
            : '<fg=green;options=bold>Tout est en ordre.</>');

        return self::SUCCESS;
    }

    /**
     * @param  callable(): AiProvider  $check
     */
    private function checkConfiguration(string $label, string $section, callable $check): ?AiProvider
    {
        try {
            $provider = $check();
        } catch (AiConfigurationException $exception) {
            $this->ko($label, $exception->getMessage());

            return null;
        }

        $detail = $provider->value.', modèle '.config("ai.{$section}.model");
        $this->ok($label, $provider->needsServer() ? $detail.', serveur '.$this->serverAddress((string) config("ai.{$section}.url")) : $detail);

        return $provider;
    }

    private function checkVectorColumn(VectorColumnDimension $vectorColumn, bool $embeddingsConfigured): void
    {
        $label = 'Colonne VECTOR de document_chunks';

        if (! $embeddingsConfigured) {
            $this->note($label, 'non vérifiée (configuration des embeddings invalide)');

            return;
        }

        try {
            $vectorColumn->assertMatches((int) config('ai.embeddings.dim'));
        } catch (AiConfigurationException $exception) {
            $this->ko($label, $exception->getMessage());

            return;
        } catch (Throwable $exception) {
            report($exception);
            $this->ko($label, 'base de données injoignable (détail dans le journal)');

            return;
        }

        $this->ok($label, config('ai.embeddings.dim').' dimensions, comme EMBED_DIM');
    }

    /**
     * Indexation des documents (lecture seule, aucun appel à l'IA). Toujours une ligne
     * d'information : des documents en attente ou en échec ne sont pas une panne de l'IA. Un passage
     * sans signe de vie est un avertissement (ATTN) : il retire « Tout est en ordre » sans faire échouer
     * la commande, la récupération automatique le passera en échec s'il ne repart pas.
     */
    private function checkIndexing(IndexingStatistics $indexing): void
    {
        $label = 'Indexation des documents';

        try {
            $summary = $indexing->summary();
            $waiting = $indexing->waitingTooLong();
        } catch (Throwable $exception) {
            report($exception);
            $this->note($label, 'illisible, base de données inaccessible (détail dans le journal)');

            return;
        }

        $this->note($label, "{$summary['pending']} en attente, {$summary['processing']} en cours, {$summary['failed']} en échec ; {$summary['staleChunks']} morceau(x) d’un ancien modèle");

        if ($summary['stalled'] > 0) {
            $this->warning('Indexation sans progrès', $summary['stalled'].' document(s) sans signe de vie depuis plus de '.intdiv(IndexingStatistics::STALL_WARNING_SECONDS, 60).' min (worker arrêté ? voir docs/deploy.md § 9)');
        }

        if ($waiting > 0) {
            $this->warning('Documents en attente', $waiting.' document(s) depuis plus de '.config('documents.indexing.watch_minutes').' min (worker arrêté ? voir docs/deploy.md § 9)');
        }
    }

    /**
     * Le modèle de génération configuré a-t-il un prix en vigueur dans la grille (docs/ai.md § 26) ? Sans prix,
     * les réponses fonctionnent mais leur coût reste vide : une ligne d'information, jamais un échec.
     * Lecture de la base seulement (aucun appel à l'IA, même sans --quick).
     */
    private function checkPricing(AiPriceList $prices): void
    {
        $model = (string) config('ai.llm.model');

        if ($model === '') {
            return;
        }

        try {
            $price = $prices->priceFor($model, now());
        } catch (Throwable $exception) {
            report($exception);
            $this->note('Grille tarifaire', 'illisible, base de données inaccessible (détail dans le journal)');

            return;
        }

        if ($price === null) {
            $this->note('Modèle sans prix', "{$model} n’a aucun prix en vigueur, le coût de ses requêtes restera vide (voir docs/ai.md § 26)");
        }
    }

    /**
     * Variables du .env mal écrites ou hors bornes (config/ai.php les a remplacées par leur valeur
     * par défaut) : une ligne d'information chacune, avec la valeur utilisée, jamais la valeur écrite.
     */
    private function reportIgnoredVariables(): void
    {
        $ignored = config('ai.ignored_variables', []);

        foreach (is_array($ignored) ? $ignored : [] as $entry) {
            if (! is_array($entry) || ! isset($entry['variable'], $entry['used'], $entry['expected'])) {
                continue;
            }

            $this->note('Variable ignorée', "{$entry['variable']} mal écrite ou hors bornes (attendu\u{00A0}: {$entry['expected']}), valeur utilisée\u{00A0}: {$entry['used']}");
        }
    }

    private function checkEmbeddings(AiProvider $provider): void
    {
        $label = 'Embedding court';
        $loaded = null;

        if ($provider === AiProvider::Ollama) {
            $circuitUsable = $this->circuitIsUsable('Disjoncteur des embeddings', 'embeddings');
            $installed = $this->installedState('Modèle d’embeddings', 'embeddings');

            if (! $circuitUsable) {
                $this->note($label, 'mesure ignorée (disjoncteur ouvert)');

                return;
            }

            if ($installed === false) {
                $this->note($label, 'mesure ignorée (modèle absent)');

                return;
            }

            $loaded = $this->loadedState('Modèle d’embeddings', 'embeddings');
        }

        try {
            $start = hrtime(true);
            $result = app(EmbeddingGenerator::class)->embed('Bonjour, ceci est un test de diagnostic.');
            $elapsed = hrtime(true) - $start;
        } catch (AiProviderException $exception) {
            $this->providerFailure($label, $exception);

            return;
        } catch (AiConfigurationException $exception) {
            $this->ko($label, $exception->getMessage());

            return;
        } catch (Throwable $exception) {
            $this->unexpectedFailure($label, $exception);

            return;
        }

        if ($result->dimensions() !== (int) config('ai.embeddings.dim')) {
            $this->ko($label, "le modèle renvoie {$result->dimensions()} dimensions, EMBED_DIM en attend ".config('ai.embeddings.dim'));

            return;
        }

        $this->ok($label, "{$result->dimensions()} dimensions en {$this->duration($elapsed)}".$this->loadedNote($loaded));
    }

    private function checkGeneration(AiProvider $provider): void
    {
        $label = 'Génération courte';
        $loaded = null;

        $circuitUsable = $provider !== AiProvider::Ollama || $this->circuitIsUsable('Disjoncteur de la génération', 'llm');

        $busy = $this->checkQueue();

        // Vérifié même quand la mesure est sautée (file occupée, disjoncteur ouvert) : un modèle
        // absent fait échouer toutes les questions, ai:check ne doit pas dire « Tout est en ordre ».
        $installed = $provider === AiProvider::Ollama ? $this->installedState('Modèle de génération', 'llm') : null;

        if (! $circuitUsable) {
            $this->note($label, 'mesure ignorée (disjoncteur ouvert)');

            return;
        }

        if ($installed === false) {
            $this->note($label, 'mesure ignorée (modèle absent)');

            return;
        }

        if ($busy && ! $this->option('force')) {
            $this->note('File occupée', 'mesure de génération ignorée (--force pour la lancer quand même)');

            return;
        }

        if ($provider === AiProvider::Ollama) {
            $loaded = $this->loadedState('Modèle de génération', 'llm');
        }

        try {
            $measure = $this->measureStream();
        } catch (AiProviderException $exception) {
            $this->providerFailure($label, $exception);

            return;
        } catch (AiConfigurationException $exception) {
            $this->ko($label, $exception->getMessage());

            return;
        } catch (Throwable $exception) {
            $this->unexpectedFailure($label, $exception);

            return;
        }

        if ($measure['chunks'] === 0) {
            $this->ko($label, 'le modèle n’a renvoyé aucun morceau de texte');

            return;
        }

        $tokens = $measure['tokens'] === null ? '' : ", {$measure['tokens']} tokens";
        $this->ok($label, "premier morceau en {$this->duration($measure['first'])}, total {$this->duration($measure['total'])}{$tokens}".$this->loadedNote($loaded));
    }

    /**
     * Lit le flux jusqu'au bout et mesure le premier morceau et le total (en nanosecondes).
     * Le texte reçu n'est ni gardé ni affiché.
     *
     * @return array{first: int, total: int, chunks: int, tokens: ?int}
     */
    private function measureStream(): array
    {
        $options = GenerationOptions::fromConfig()->withMaxTokens(self::MAX_TOKENS);
        $prompt = 'Réponds par un seul mot. Diagnostic n°'.bin2hex(random_bytes(4));

        // La requête part dès l'appel de stream() : le chronomètre démarre avant, pas après.
        $start = hrtime(true);
        $stream = app(TextGenerator::class)->stream([ChatMessage::user($prompt)], $options);
        $first = 0;
        $chunks = 0;

        foreach ($stream as $chunk) {
            if ($chunks === 0) {
                $first = hrtime(true) - $start;
            }

            $chunks++;
        }

        $total = hrtime(true) - $start;

        return ['first' => $first, 'total' => $total, 'chunks' => $chunks, 'tokens' => $stream->getReturn()->outputTokens];
    }

    /**
     * File d'attente (lecture seule). Renvoie vrai si une question est en cours ou attend.
     */
    private function checkQueue(): bool
    {
        $label = 'File d’attente';

        try {
            $snapshot = GenerationQueue::fromConfig()->snapshot();
        } catch (Throwable $exception) {
            report($exception);
            $this->ko($label, 'illisible, base de données ou table ai_queue_tickets inaccessible (php artisan migrate ?). Détail dans le journal');

            return false;
        }

        $this->ok($label, "{$snapshot['running']} en cours, {$snapshot['waiting']} en attente");

        return $snapshot['running'] + $snapshot['waiting'] > 0;
    }

    /**
     * Affiche l'état du disjoncteur d'une section. Faux seulement s'il est ouvert (la mesure
     * échouerait aussitôt) ; « en essai » laisse passer l'appel de mesure, qui sert d'essai.
     */
    private function circuitIsUsable(string $label, string $section): bool
    {
        try {
            $circuit = OllamaCircuitBreaker::fromConfig($section);
            $state = $circuit->state();
            $failures = $circuit->failureCount();
        } catch (Throwable $exception) {
            report($exception);
            $this->ko($label, 'illisible (détail dans le journal)');

            return true;
        }

        match ($state) {
            CircuitState::Closed => $this->ok($label, 'fermé'),
            CircuitState::Open => $this->ko($label, 'ouvert : les appels sont refusés d’avance pendant quelques secondes'),
            CircuitState::Trial => $this->note($label, "en essai ({$failures} pannes récentes) : l’appel de mesure sert d’essai"),
        };

        return $state !== CircuitState::Open;
    }

    /**
     * Le modèle est-il déjà en mémoire ? Null si Ollama ne le dit pas : ligne d'information,
     * jamais un échec (c'est un détail du diagnostic, pas une condition de bon fonctionnement).
     */
    private function loadedState(string $label, string $section): ?bool
    {
        try {
            return (new OllamaLoadedModels(OllamaClient::fromConfig($section)))->isLoaded((string) config("ai.{$section}.model"));
        } catch (AiProviderException) {
            $this->note($label, 'chargement inconnu (Ollama ne répond pas à /api/ps)');

            return null;
        }
    }

    /**
     * Le modèle est-il installé dans Ollama (/api/tags) ? KO s'il manque ; null (ligne
     * d'information) si Ollama ne répond pas : la mesure qui suit dira si le serveur est en panne.
     */
    private function installedState(string $label, string $section): ?bool
    {
        $model = (string) config("ai.{$section}.model");

        try {
            $installed = (new OllamaLoadedModels(OllamaClient::fromConfig($section)))->isInstalled($model);
        } catch (AiProviderException) {
            $this->note($label, 'présence inconnue (Ollama ne répond pas à /api/tags)');

            return null;
        }

        $installed
            ? $this->ok($label, "{$model} installé dans Ollama")
            : $this->ko($label, "{$model} absent d’Ollama\u{00A0}: toutes les demandes échoueront (sur le serveur\u{00A0}: ollama pull {$model})");

        return $installed;
    }

    private function loadedNote(?bool $loaded): string
    {
        return match ($loaded) {
            true => ' (modèle déjà chargé)',
            false => ' (modèle chargé à l’appel : plus lent)',
            null => '',
        };
    }

    private function providerFailure(string $label, AiProviderException $exception): void
    {
        $status = $exception->status === null ? '' : ", HTTP {$exception->status}";
        $this->ko($label, "échec « {$exception->kind()} »{$status} après {$exception->attempts} appel(s). Message affiché à l’utilisateur : ".AiErrorMessage::for($exception));
    }

    private function unexpectedFailure(string $label, Throwable $exception): void
    {
        report($exception);
        $this->ko($label, 'erreur inattendue ('.class_basename($exception).', détail dans le journal)');
    }

    /**
     * Schéma, hôte et port seulement : ni identifiants, ni chemin, ni paramètres.
     */
    private function serverAddress(string $url): string
    {
        $parts = parse_url($url);

        if (! is_array($parts) || ! isset($parts['scheme'], $parts['host'])) {
            return 'adresse illisible';
        }

        return $parts['scheme'].'://'.$parts['host'].(isset($parts['port']) ? ':'.$parts['port'] : '');
    }

    private function duration(int $nanoseconds): string
    {
        if ($nanoseconds < 1000 * self::NANOSECONDS_PER_MILLISECOND) {
            return intdiv($nanoseconds, self::NANOSECONDS_PER_MILLISECOND)."\u{00A0}ms";
        }

        return str_replace('.', ',', number_format($nanoseconds / (1000 * self::NANOSECONDS_PER_MILLISECOND), 1, '.', ''))."\u{00A0}s";
    }

    private function ok(string $label, string $detail): void
    {
        $this->printLine('<fg=green;options=bold>OK  </>', $label, $detail);
    }

    private function ko(string $label, string $detail): void
    {
        $this->koCount++;
        $this->printLine('<fg=red;options=bold>KO  </>', $label, $detail);
    }

    private function warning(string $label, string $detail): void
    {
        $this->warningCount++;
        $this->printLine('<fg=yellow;options=bold>ATTN</>', $label, $detail);
    }

    private function note(string $label, string $detail): void
    {
        $this->printLine('<fg=yellow;options=bold>INFO</>', $label, $detail);
    }

    private function printLine(string $status, string $label, string $detail): void
    {
        $this->line($status.' '.OutputFormatter::escape("{$label}\u{00A0}: {$detail}"));
    }
}
