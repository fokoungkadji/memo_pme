<?php

namespace Tests\Feature\Ai;

use App\Ai\Contracts\EmbeddingGenerator;
use App\Ai\Contracts\TextGenerator;
use App\Ai\Data\GenerationOptions;
use App\Ai\Exceptions\AiProviderUnavailableException;
use App\Ai\Testing\FakeEmbeddingGenerator;
use App\Ai\Testing\FakeTextGenerator;
use App\Ai\VectorColumnDimension;
use App\Enums\IndexingStatus;
use App\Models\AiPricing;
use App\Models\Document;
use App\Models\DocumentChunk;
use Generator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\Fixtures\ChunkedStream;
use Tests\Fixtures\ScriptedTextGenerator;
use Tests\TestCase;

/**
 * Commande ai:check : une ligne OK ou KO par vérification, code de sortie 1 au premier échec,
 * aucune donnée sensible. Faux fournisseurs pour la logique, Http::fake pour Ollama.
 */
class AiCheckCommandTest extends TestCase
{
    use RefreshDatabase;

    private const string NBSP = "\u{00A0}";

    private FakeTextGenerator $text;

    private FakeEmbeddingGenerator $embeddings;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        Http::preventStrayRequests();
        Config::set('ai.embeddings.dim', 768);
        $this->text = new FakeTextGenerator;
        $this->embeddings = new FakeEmbeddingGenerator(768);
        $this->app->instance(TextGenerator::class, $this->text);
        $this->app->instance(EmbeddingGenerator::class, $this->embeddings);
    }

    public function test_everything_fine_gives_one_ok_line_per_check_and_exit_code_zero(): void
    {
        $output = $this->check();

        $this->assertSame(0, $output['code']);
        $this->assertStringNotContainsString('KO', $output['text']);

        foreach ([
            'OK   Configuration de la génération'.self::NBSP.': fake, modèle',
            'OK   Configuration des embeddings'.self::NBSP.': fake, modèle',
            'OK   Colonne VECTOR de document_chunks'.self::NBSP.': 768 dimensions, comme EMBED_DIM',
            'OK   Embedding court'.self::NBSP.': 768 dimensions en',
            'OK   File d’attente'.self::NBSP.': 0 en cours, 0 en attente',
            'OK   Génération courte'.self::NBSP.': premier morceau en',
            'Tout est en ordre.',
        ] as $line) {
            $this->assertStringContainsString($line, $output['text']);
        }

        $this->text->assertSentCount(1);
        $this->embeddings->assertEmbedded('Bonjour, ceci est un test de diagnostic.');
    }

    public function test_each_ignored_variable_is_an_information_line_with_the_value_used_in_both_modes(): void
    {
        Config::set('ai.ignored_variables', [
            ['variable' => 'LLM_TIMEOUT', 'used' => '150', 'expected' => 'un entier de 1 à 170'],
            ['variable' => 'RAG_INDEX_PAUSE', 'used' => 'true', 'expected' => 'true ou false'],
        ]);

        foreach ([[], ['--quick' => true]] as $options) {
            $output = $this->check($options);

            $this->assertSame(0, $output['code']);
            $this->assertStringContainsString(
                'INFO Variable ignorée'.self::NBSP.': LLM_TIMEOUT mal écrite ou hors bornes (attendu'.self::NBSP.': un entier de 1 à 170), valeur utilisée'.self::NBSP.': 150',
                $output['text'],
            );
            $this->assertStringContainsString('INFO Variable ignorée'.self::NBSP.': RAG_INDEX_PAUSE mal écrite ou hors bornes', $output['text']);
        }
    }

    public function test_no_ignored_variable_means_no_line(): void
    {
        Config::set('ai.ignored_variables', []);

        $this->assertStringNotContainsString('Variable ignorée', $this->check(['--quick' => true])['text']);
    }

    public function test_a_variable_ignored_in_the_env_file_is_reported_without_its_written_value(): void
    {
        // env() lit $_SERVER et $_ENV avant getenv() : en CI, le .env y a déjà mis LLM_MAX_TOKENS=300.
        $previous = [getenv('LLM_MAX_TOKENS'), $_ENV['LLM_MAX_TOKENS'] ?? null, $_SERVER['LLM_MAX_TOKENS'] ?? null];
        putenv('LLM_MAX_TOKENS=secret-colle-ici');
        $_ENV['LLM_MAX_TOKENS'] = $_SERVER['LLM_MAX_TOKENS'] = 'secret-colle-ici';

        try {
            Config::set('ai', require config_path('ai.php'));
        } finally {
            putenv($previous[0] === false ? 'LLM_MAX_TOKENS' : "LLM_MAX_TOKENS={$previous[0]}");
            $this->restoreVariable($_ENV, $previous[1]);
            $this->restoreVariable($_SERVER, $previous[2]);
        }

        Config::set('ai.embeddings.dim', 768);
        $output = $this->check(['--quick' => true]);

        $this->assertStringContainsString('INFO Variable ignorée'.self::NBSP.': LLM_MAX_TOKENS', $output['text']);
        $this->assertStringContainsString('valeur utilisée'.self::NBSP.': 300', $output['text']);
        $this->assertStringNotContainsString('secret', $output['text']);
    }

    public function test_it_reports_a_generation_model_without_price_as_information_only(): void
    {
        config(['ai.llm.model' => 'modele-sans-prix']);

        foreach ([[], ['--quick' => true]] as $options) {
            $output = $this->check($options);

            $this->assertSame(0, $output['code'], 'Un modèle sans prix n\'est jamais un échec.');
            $this->assertStringContainsString(
                'INFO Modèle sans prix'.self::NBSP.': modele-sans-prix n’a aucun prix en vigueur, le coût de ses requêtes restera vide',
                $output['text'],
            );
        }
    }

    public function test_it_stays_silent_when_the_generation_model_has_a_price(): void
    {
        config(['ai.llm.model' => 'llama3.2:latest']);
        AiPricing::factory()->create(['model' => 'llama3.2']);

        $output = $this->check(['--quick' => true]);

        $this->assertSame(0, $output['code']);
        $this->assertStringNotContainsString('Modèle sans prix', $output['text']);
    }

    public function test_it_reports_the_indexing_state_as_information_only(): void
    {
        config(['ai.embeddings.model' => 'nomic-embed-text']);
        Document::factory()->create();
        Document::factory()->pending()->create();
        Document::factory()->create(['indexing_status' => IndexingStatus::Processing]);
        Document::factory()->create(['indexing_status' => IndexingStatus::Failed]);
        Document::factory()->create(['indexing_status' => IndexingStatus::Failed]);
        $document = Document::factory()->indexed()->create(['title' => 'Contrat secret']);
        DocumentChunk::factory()->for($document)->create(['embedding_model' => 'nomic-embed-text']);
        DocumentChunk::factory()->for($document)->create(['embedding_model' => 'old-model']);

        foreach ([[], ['--quick' => true]] as $options) {
            $output = $this->check($options);

            $this->assertSame(0, $output['code']);
            $this->assertStringContainsString(
                'INFO Indexation des documents'.self::NBSP.': 1 en attente, 1 en cours, 2 en échec'.self::NBSP.'; 1 morceau(x) d’un ancien modèle',
                $output['text'],
            );
            $this->assertStringNotContainsString('Contrat secret', $output['text']);
        }
    }

    public function test_an_indexation_without_any_sign_of_life_is_a_warning(): void
    {
        $stalled = Document::factory()->create(['indexing_status' => IndexingStatus::Processing, 'title' => 'Contrat secret']);
        Document::query()->whereKey($stalled->id)->update(['updated_at' => now()->subMinutes(8)]);
        Document::factory()->create(['indexing_status' => IndexingStatus::Processing]);

        foreach ([[], ['--quick' => true]] as $options) {
            $output = $this->check($options);

            $this->assertSame(0, $output['code']);
            $this->assertStringContainsString('ATTN Indexation sans progrès'.self::NBSP.': 1 document(s) sans signe de vie depuis plus de 3 min', $output['text']);
            $this->assertStringContainsString('1 avertissement(s)', $output['text']);
            $this->assertStringNotContainsString('Tout est en ordre', $output['text']);
            $this->assertStringNotContainsString('Contrat secret', $output['text']);
        }
    }

    public function test_an_indexation_that_progresses_is_not_a_warning(): void
    {
        Document::factory()->create(['indexing_status' => IndexingStatus::Processing]);

        $output = $this->check();

        $this->assertStringNotContainsString('ATTN', $output['text']);
        $this->assertStringContainsString('Tout est en ordre', $output['text']);
    }

    public function test_the_generation_measure_is_short_and_unique(): void
    {
        $this->check();
        $this->check();

        $calls = $this->text->calls();
        $this->assertSame(8, $calls[0]['options']->maxTokens);
        $this->assertNotSame($calls[0]['messages'][0]->content, $calls[1]['messages'][0]->content);
    }

    /**
     * @param  array<string, mixed>  $settings
     */
    #[DataProvider('invalidConfigurations')]
    public function test_an_invalid_configuration_is_a_ko_line_naming_the_variable_and_the_exit_code_is_not_zero(array $settings, string $variable): void
    {
        foreach ($settings as $key => $value) {
            Config::set($key, $value);
        }

        $output = $this->check();

        $this->assertSame(1, $output['code']);
        $this->assertMatchesRegularExpression('/^KO   Configuration (de la génération|des embeddings).*'.$variable.'/mu', $output['text']);
        $this->assertStringContainsString('vérification(s) en échec.', $output['text']);
    }

    /**
     * @return array<string, array{array<string, mixed>, string}>
     */
    public static function invalidConfigurations(): array
    {
        return [
            'génération : fournisseur vide' => [['ai.llm.provider' => ''], 'LLM_PROVIDER'],
            'génération : fournisseur inconnu' => [['ai.llm.provider' => 'openai'], 'LLM_PROVIDER'],
            'génération : adresse absente' => [['ai.llm.provider' => 'ollama', 'ai.llm.url' => ''], 'LLM_API_URL'],
            'génération : adresse sans http' => [['ai.llm.provider' => 'ollama', 'ai.llm.url' => 'ollama.test'], 'LLM_API_URL'],
            'génération : adresse avec /v1' => [['ai.llm.provider' => 'ollama', 'ai.llm.url' => 'http://ollama.test/v1'], 'LLM_API_URL'],
            'génération : modèle vide' => [['ai.llm.provider' => 'ollama', 'ai.llm.url' => 'http://ollama.test', 'ai.llm.model' => ''], 'LLM_MODEL'],
            'embeddings : adresse absente' => [['ai.embeddings.provider' => 'ollama', 'ai.embeddings.url' => ''], 'EMBED_API_URL'],
            'embeddings : modèle vide' => [['ai.embeddings.provider' => 'ollama', 'ai.embeddings.url' => 'http://ollama.test', 'ai.embeddings.model' => ''], 'EMBED_MODEL'],
            'embeddings : dimension absente' => [['ai.embeddings.dim' => null], 'EMBED_DIM'],
            'génération : keep_alive illisible' => [['ai.llm.provider' => 'ollama', 'ai.llm.url' => 'http://ollama.test', 'ai.llm.model' => 'llama3.2', 'ai.llm.keep_alive' => 'abc'], 'LLM_KEEP_ALIVE'],
            'embeddings : adresse avec /API' => [['ai.embeddings.provider' => 'ollama', 'ai.embeddings.url' => 'http://ollama.test/API', 'ai.embeddings.model' => 'nomic-embed-text'], 'EMBED_API_URL'],
        ];
    }

    public function test_an_invalid_block_does_not_hide_the_others(): void
    {
        Config::set('ai.llm.provider', '');

        $output = $this->check();

        $this->assertStringContainsString('OK   Configuration des embeddings', $output['text']);
        $this->assertStringContainsString('OK   Embedding court', $output['text']);
        $this->assertStringNotContainsString('Génération courte', $output['text']);
    }

    public function test_the_column_is_not_checked_when_the_embedding_configuration_is_invalid(): void
    {
        Config::set('ai.embeddings.dim', null);

        $output = $this->check();

        $this->assertStringContainsString('INFO Colonne VECTOR de document_chunks'.self::NBSP.': non vérifiée', $output['text']);
        $this->assertSame(1, $output['code']);
    }

    public function test_a_dimension_that_differs_from_the_column_is_a_ko_with_the_fix(): void
    {
        Config::set('ai.embeddings.dim', 384);
        $this->app->instance(EmbeddingGenerator::class, new FakeEmbeddingGenerator(384));

        $output = $this->check();

        $this->assertSame(1, $output['code']);
        $this->assertStringContainsString('KO   Colonne VECTOR de document_chunks'.self::NBSP.': EMBED_DIM=384 mais la colonne VECTOR de document_chunks fait 768 dimensions', $output['text']);
    }

    public function test_a_missing_vector_column_is_a_ko(): void
    {
        $this->app->instance(VectorColumnDimension::class, new class extends VectorColumnDimension
        {
            public function current(): ?int
            {
                return null;
            }
        });

        $output = $this->check();

        $this->assertSame(1, $output['code']);
        $this->assertStringContainsString('KO   Colonne VECTOR de document_chunks'.self::NBSP.': La colonne VECTOR de document_chunks est introuvable', $output['text']);
    }

    public function test_an_unreachable_database_is_a_ko_without_the_technical_message(): void
    {
        $this->app->instance(VectorColumnDimension::class, new class extends VectorColumnDimension
        {
            public function current(): ?int
            {
                throw new RuntimeException('SQLSTATE[HY000] [2002] Connection refused (host=10.1.2.3 password=hunter2)');
            }
        });

        $output = $this->check();

        $this->assertSame(1, $output['code']);
        $this->assertStringContainsString('KO   Colonne VECTOR de document_chunks'.self::NBSP.': base de données injoignable', $output['text']);
        $this->assertStringNotContainsString('hunter2', $output['text']);
        $this->assertStringNotContainsString('10.1.2.3', $output['text']);
    }

    public function test_an_embedding_with_the_wrong_size_is_a_ko(): void
    {
        $this->app->instance(EmbeddingGenerator::class, new FakeEmbeddingGenerator(384));

        $output = $this->check();

        $this->assertSame(1, $output['code']);
        $this->assertStringContainsString('KO   Embedding court'.self::NBSP.': le modèle renvoie 384 dimensions, EMBED_DIM en attend 768', $output['text']);
    }

    public function test_an_embedding_provider_error_is_a_ko_with_its_kind_and_the_user_message(): void
    {
        $this->app->instance(EmbeddingGenerator::class, new class implements EmbeddingGenerator
        {
            public function embed(string $text): never
            {
                throw AiProviderUnavailableException::connectionRefused('ollama');
            }

            public function embedMany(array $texts): never
            {
                throw AiProviderUnavailableException::connectionRefused('ollama');
            }
        });

        $output = $this->check();

        $this->assertSame(1, $output['code']);
        $this->assertMatchesRegularExpression('/^KO   Embedding court.*échec «\x{00A0}.+\x{00A0}».*appel\(s\)\. Message affiché à l’utilisateur.*indisponible/mu', $output['text']);
        $this->assertStringContainsString('OK   Génération courte', $output['text'], 'Un échec n’empêche pas les autres mesures.');
    }

    public function test_the_time_to_first_piece_includes_the_request_sent_when_the_stream_is_opened(): void
    {
        $this->app->instance(TextGenerator::class, new class extends ScriptedTextGenerator
        {
            public function __construct()
            {
                parent::__construct(['Bon']);
            }

            public function stream(array $messages, ?GenerationOptions $options = null): Generator
            {
                usleep(120_000);

                return parent::stream($messages, $options);
            }
        });

        $output = $this->check();

        $this->assertSame(1, preg_match('/premier morceau en (\d+)\x{00A0}ms/u', $output['text'], $matches), $output['text']);
        $this->assertGreaterThanOrEqual(100, (int) $matches[1]);
    }

    public function test_a_failure_before_the_first_piece_is_a_ko(): void
    {
        $this->app->instance(TextGenerator::class, new ScriptedTextGenerator([], AiProviderUnavailableException::connectionRefused('ollama')));

        $output = $this->check();

        $this->assertSame(1, $output['code']);
        $this->assertStringContainsString('KO   Génération courte'.self::NBSP.': échec', $output['text']);
    }

    public function test_a_failure_in_the_middle_of_the_stream_is_a_ko(): void
    {
        $this->app->instance(TextGenerator::class, new ScriptedTextGenerator(['Bon'], AiProviderUnavailableException::connectionRefused('ollama')));

        $output = $this->check();

        $this->assertSame(1, $output['code']);
        $this->assertStringContainsString('KO   Génération courte'.self::NBSP.': échec', $output['text']);
        $this->assertStringNotContainsString('Bon ', $output['text']);
    }

    public function test_an_empty_stream_is_a_ko(): void
    {
        $this->app->instance(TextGenerator::class, new ScriptedTextGenerator([]));

        $output = $this->check();

        $this->assertSame(1, $output['code']);
        $this->assertStringContainsString('KO   Génération courte'.self::NBSP.': le modèle n’a renvoyé aucun morceau de texte', $output['text']);
    }

    public function test_an_unexpected_error_is_a_ko_without_its_message(): void
    {
        $this->app->instance(TextGenerator::class, new ScriptedTextGenerator([], new RuntimeException('mot de passe base = hunter2')));

        $output = $this->check();

        $this->assertSame(1, $output['code']);
        $this->assertStringContainsString('KO   Génération courte'.self::NBSP.': erreur inattendue (RuntimeException', $output['text']);
        $this->assertStringNotContainsString('hunter2', $output['text']);
    }

    public function test_a_busy_queue_skips_the_generation_measure_but_not_the_embedding(): void
    {
        $this->ticket(started: true);
        $this->ticket(started: false);

        $output = $this->check();

        $this->assertSame(0, $output['code']);
        $this->assertStringContainsString('OK   File d’attente'.self::NBSP.': 1 en cours, 1 en attente', $output['text']);
        $this->assertStringContainsString('INFO File occupée'.self::NBSP.': mesure de génération ignorée', $output['text']);
        $this->assertStringNotContainsString('Génération courte', $output['text']);
        $this->text->assertNothingSent();
        $this->assertStringContainsString('OK   Embedding court', $output['text']);
    }

    public function test_a_queue_with_only_a_waiting_question_also_skips_the_measure(): void
    {
        $this->ticket(started: false);

        $output = $this->check();

        $this->assertStringContainsString('0 en cours, 1 en attente', $output['text']);
        $this->assertStringContainsString('File occupée'.self::NBSP.': mesure de génération ignorée', $output['text']);
        $this->text->assertNothingSent();
    }

    public function test_force_measures_the_generation_even_when_the_queue_is_busy(): void
    {
        $this->ticket(started: true);

        $output = $this->check(['--force' => true]);

        $this->assertSame(0, $output['code']);
        $this->assertStringContainsString('OK   Génération courte', $output['text']);
        $this->assertStringNotContainsString('File occupée', $output['text']);
        $this->text->assertSentCount(1);
        $this->assertSame(1, DB::table('ai_queue_tickets')->count(), 'Le diagnostic ne prend pas et ne rend pas de place.');
    }

    public function test_an_abandoned_ticket_does_not_make_the_queue_busy(): void
    {
        DB::table('ai_queue_tickets')->insert(['user_id' => null, 'created_at' => now()->subHour(), 'heartbeat_at' => now()->subHour(), 'started_at' => now()->subHour()]);

        $output = $this->check();

        $this->assertStringContainsString('0 en cours, 0 en attente', $output['text']);
        $this->assertStringContainsString('OK   Génération courte', $output['text']);
    }

    public function test_the_command_leaves_no_ticket_in_the_queue(): void
    {
        $this->check();

        $this->assertSame(0, DB::table('ai_queue_tickets')->count());
    }

    public function test_quick_checks_only_the_configuration_and_the_column(): void
    {
        $this->useOllama();
        $this->ticket(started: true);

        $output = $this->check(['--quick' => true]);

        $this->assertSame(0, $output['code']);
        $this->assertStringContainsString('OK   Configuration de la génération', $output['text']);
        $this->assertStringContainsString('OK   Colonne VECTOR', $output['text']);
        $this->assertStringContainsString('Configuration valide (aucun appel à l’IA', $output['text']);

        foreach (['Embedding court', 'Génération courte', 'File d’attente', 'File occupée', 'Disjoncteur', 'Modèle'] as $absent) {
            $this->assertStringNotContainsString($absent, $output['text']);
        }

        Http::assertNothingSent();
    }

    public function test_quick_still_fails_on_an_invalid_configuration(): void
    {
        Config::set('ai.llm.provider', '');

        $output = $this->check(['--quick' => true]);

        $this->assertSame(1, $output['code']);
        $this->assertStringContainsString('KO   Configuration de la génération', $output['text']);
    }

    public function test_with_ollama_it_reports_the_circuit_and_a_model_that_is_already_loaded(): void
    {
        $this->useOllama();
        $this->fakeOllama(loaded: ['nomic-embed-text:latest', 'llama3.2:latest']);

        $output = $this->check();

        $this->assertSame(0, $output['code']);
        $this->assertStringContainsString('OK   Configuration de la génération'.self::NBSP.': ollama, modèle llama3.2, serveur http://ollama.test:11434', $output['text']);
        $this->assertStringContainsString('OK   Disjoncteur de la génération'.self::NBSP.': fermé', $output['text']);
        $this->assertStringContainsString('OK   Disjoncteur des embeddings'.self::NBSP.': fermé', $output['text']);
        $this->assertMatchesRegularExpression('/OK   Embedding court.*: 768 dimensions en .*\(modèle déjà chargé\)/mu', $output['text']);
        $this->assertMatchesRegularExpression('/OK   Génération courte.*premier morceau en .*total .*9 tokens.*\(modèle déjà chargé\)/mu', $output['text']);
    }

    public function test_installed_models_are_ok_lines(): void
    {
        $this->useOllama();
        $this->fakeOllama(loaded: []);

        $output = $this->check();

        $this->assertStringContainsString('OK   Modèle de génération'.self::NBSP.': llama3.2 installé dans Ollama', $output['text']);
        $this->assertStringContainsString('OK   Modèle d’embeddings'.self::NBSP.': nomic-embed-text installé dans Ollama', $output['text']);
    }

    public function test_a_missing_generation_model_is_a_ko_even_when_the_queue_is_busy(): void
    {
        $this->useOllama();
        $this->fakeOllama(loaded: [], installed: ['nomic-embed-text:latest']);
        $this->ticket(started: true);

        $output = $this->check();

        $this->assertSame(1, $output['code']);
        $this->assertStringContainsString('KO   Modèle de génération'.self::NBSP.': llama3.2 absent d’Ollama', $output['text']);
        $this->assertStringContainsString('ollama pull llama3.2', $output['text']);
        $this->assertStringNotContainsString('Tout est en ordre', $output['text']);
    }

    public function test_a_missing_generation_model_is_a_ko_even_when_the_circuit_is_open(): void
    {
        $this->useOllama();
        $this->fakeOllama(loaded: [], installed: ['nomic-embed-text:latest']);
        Cache::put('ai:circuit:llm:open', true, 15);

        $output = $this->check();

        $this->assertStringContainsString('KO   Modèle de génération'.self::NBSP.': llama3.2 absent d’Ollama', $output['text']);
    }

    public function test_a_missing_model_skips_its_measure(): void
    {
        $this->useOllama();
        $this->fakeOllama(loaded: [], installed: []);

        $output = $this->check();

        $this->assertSame(1, $output['code']);
        $this->assertStringContainsString('KO   Modèle d’embeddings'.self::NBSP.': nomic-embed-text absent d’Ollama', $output['text']);
        $this->assertStringContainsString('INFO Embedding court'.self::NBSP.': mesure ignorée (modèle absent)', $output['text']);
        $this->assertStringContainsString('INFO Génération courte'.self::NBSP.': mesure ignorée (modèle absent)', $output['text']);
        Http::assertNotSent(fn (Request $request): bool => str_ends_with($request->url(), '/api/chat') || str_ends_with($request->url(), '/api/embed'));
    }

    public function test_an_unreachable_model_list_is_an_info_line_and_the_measures_go_ahead(): void
    {
        $this->useOllama();
        $this->fakeOllama(loaded: [], installed: null);

        $output = $this->check();

        $this->assertSame(0, $output['code']);
        $this->assertStringContainsString('INFO Modèle de génération'.self::NBSP.': présence inconnue (Ollama ne répond pas à /api/tags)', $output['text']);
        $this->assertStringContainsString('OK   Génération courte', $output['text']);
        $this->assertStringContainsString('OK   Embedding court', $output['text']);
    }

    public function test_quick_does_not_ask_ollama_for_its_models(): void
    {
        $this->useOllama();
        $this->fakeOllama(loaded: []);

        $this->check(['--quick' => true]);

        Http::assertNothingSent();
    }

    public function test_a_model_that_is_not_in_memory_is_reported_as_loaded_on_the_call(): void
    {
        $this->useOllama();
        $this->fakeOllama(loaded: []);

        $output = $this->check();

        $this->assertSame(0, $output['code']);
        $this->assertStringContainsString('(modèle chargé à l’appel : plus lent)', $output['text']);
    }

    public function test_an_unreachable_loaded_models_list_is_an_info_line_not_a_failure(): void
    {
        $this->useOllama();
        $this->fakeOllama(loaded: null);

        $output = $this->check();

        $this->assertSame(0, $output['code']);
        $this->assertStringContainsString('INFO Modèle de génération'.self::NBSP.': chargement inconnu', $output['text']);
        $this->assertStringContainsString('INFO Modèle d’embeddings'.self::NBSP.': chargement inconnu', $output['text']);
        $this->assertStringContainsString('OK   Génération courte', $output['text']);
        $this->assertStringNotContainsString('KO', $output['text']);
    }

    public function test_an_open_circuit_is_a_ko_and_its_measure_is_skipped_without_calling_the_server(): void
    {
        $this->useOllama();
        $this->fakeOllama(loaded: []);
        Cache::put('ai:circuit:llm:open', true, 15);

        $output = $this->check();

        $this->assertSame(1, $output['code']);
        $this->assertStringContainsString('KO   Disjoncteur de la génération'.self::NBSP.': ouvert', $output['text']);
        $this->assertStringContainsString('INFO Génération courte'.self::NBSP.': mesure ignorée (disjoncteur ouvert)', $output['text']);
        $this->assertStringContainsString('OK   Disjoncteur des embeddings'.self::NBSP.': fermé', $output['text']);
        $this->assertStringContainsString('OK   Embedding court', $output['text']);
        Http::assertNotSent(fn (Request $request): bool => str_ends_with($request->url(), '/api/chat'));
    }

    public function test_a_circuit_on_trial_is_an_info_line_and_the_measure_goes_ahead(): void
    {
        $this->useOllama();
        $this->fakeOllama(loaded: []);
        Cache::put('ai:circuit:llm:failures', 3, 120);

        $output = $this->check();

        $this->assertSame(0, $output['code']);
        $this->assertStringContainsString('INFO Disjoncteur de la génération'.self::NBSP.': en essai (3 pannes récentes)', $output['text']);
        $this->assertStringContainsString('OK   Génération courte', $output['text']);
    }

    public function test_a_down_server_gives_ko_lines_and_exit_code_one(): void
    {
        $this->useOllama();
        Http::fake(fn () => throw new ConnectionException('cURL error 7: Failed to connect to ollama.test port 11434'));

        $output = $this->check();

        $this->assertSame(1, $output['code']);
        $this->assertStringContainsString('KO   Embedding court'.self::NBSP.': échec', $output['text']);
        $this->assertStringContainsString('KO   Génération courte'.self::NBSP.': échec', $output['text']);
        $this->assertStringContainsString('INFO Modèle de génération'.self::NBSP.': chargement inconnu', $output['text']);
    }

    public function test_nothing_sensitive_is_ever_printed(): void
    {
        $this->useOllama();
        Config::set('ai.llm.url', 'http://admin:s3cretpass@ollama.test:11434');
        Config::set('ai.llm.key', 'sk-cle-secrete-llm');
        Config::set('ai.embeddings.key', 'sk-cle-secrete-embed');
        Http::fake(fn (Request $request) => Http::response(['error' => 'CORPS-DE-REPONSE-SECRET http://admin:s3cretpass@ollama.test'], 500));

        $output = $this->check();

        foreach (['s3cretpass', 'admin:', 'sk-cle-secrete', 'CORPS-DE-REPONSE-SECRET', 'Diagnostic n°', 'Bonjour, ceci est un test', '@ollama.test'] as $secret) {
            $this->assertStringNotContainsString($secret, $output['text']);
        }

        $this->assertStringContainsString('serveur http://ollama.test:11434', $output['text']);
    }

    public function test_the_text_of_the_answer_is_never_printed(): void
    {
        $this->text->respondWith('Contenu confidentiel du modèle');

        $output = $this->check();

        $this->assertStringNotContainsString('confidentiel', $output['text']);
    }

    /**
     * @param  array<string, mixed>  $options
     * @return array{code: int, text: string}
     */
    private function check(array $options = []): array
    {
        $code = Artisan::call('ai:check', $options);

        return ['code' => $code, 'text' => Artisan::output()];
    }

    /**
     * @param  array<string, mixed>  $variables
     */
    private function restoreVariable(array &$variables, mixed $previous): void
    {
        if ($previous === null) {
            unset($variables['LLM_MAX_TOKENS']);

            return;
        }

        $variables['LLM_MAX_TOKENS'] = $previous;
    }

    private function ticket(bool $started): void
    {
        DB::table('ai_queue_tickets')->insert([
            'user_id' => null,
            'created_at' => now(),
            'heartbeat_at' => now(),
            'started_at' => $started ? now() : null,
        ]);
    }

    private function useOllama(): void
    {
        $this->app->forgetInstance(TextGenerator::class);
        $this->app->forgetInstance(EmbeddingGenerator::class);

        foreach (['llm' => 'llama3.2', 'embeddings' => 'nomic-embed-text'] as $section => $model) {
            Config::set("ai.{$section}.provider", 'ollama');
            Config::set("ai.{$section}.url", 'http://ollama.test:11434');
            Config::set("ai.{$section}.model", $model);
            Config::set("ai.{$section}.key", null);
            Config::set("ai.{$section}.connect_timeout", 5);
            Config::set("ai.{$section}.timeout", 60);
            Config::set("ai.{$section}.keep_alive", null);
        }

        Config::set('ai.embeddings.dim', 768);
        Config::set('ai.circuit', ['failure_threshold' => 3, 'open_seconds' => 15]);
    }

    /**
     * @param  list<string>|null  $loaded  Modèles que /api/ps annonce ; null : /api/ps est en panne.
     * @param  list<string>|null  $installed  Modèles que /api/tags annonce ; null : /api/tags est en panne.
     */
    private function fakeOllama(?array $loaded, ?array $installed = ['nomic-embed-text:latest', 'llama3.2:latest']): void
    {
        Http::fake(function (Request $request) use ($loaded, $installed) {
            return match (true) {
                str_ends_with($request->url(), '/api/tags') => $installed === null
                    ? Http::response('boom', 500)
                    : Http::response(['models' => array_map(fn (string $name): array => ['name' => $name], $installed)]),
                str_ends_with($request->url(), '/api/ps') => $loaded === null
                    ? Http::response('boom', 500)
                    : Http::response(['models' => array_map(fn (string $name): array => ['name' => $name], $loaded)]),
                str_ends_with($request->url(), '/api/embed') => Http::response(['model' => 'nomic-embed-text', 'embeddings' => [array_fill(0, 768, 0.25)], 'prompt_eval_count' => 3]),
                str_ends_with($request->url(), '/api/chat') => Http::response(new ChunkedStream([
                    json_encode(['model' => 'llama3.2:latest', 'message' => ['role' => 'assistant', 'content' => 'Bon'], 'done' => false])."\n",
                    json_encode(['model' => 'llama3.2:latest', 'message' => ['role' => 'assistant', 'content' => ''], 'done' => true, 'prompt_eval_count' => 20, 'eval_count' => 9, 'total_duration' => 1_000_000_000])."\n",
                ])),
                default => Http::response('', 404),
            };
        });
    }
}
