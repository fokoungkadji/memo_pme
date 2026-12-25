<?php

namespace Tests\Feature\Security;

use App\Models\User;
use App\Support\EnsureSafeProductionConfig;
use Illuminate\Auth\SessionGuard;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Cookie;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

class ProductionConfigTest extends TestCase
{
    use RefreshDatabase;

    public function test_production_refuses_a_mailer_that_writes_links_to_the_logs(): void
    {
        $this->app->detectEnvironment(fn (): string => 'production');
        Config::set('mail.default', 'log');

        $this->expectException(RuntimeException::class);

        app(EnsureSafeProductionConfig::class)();
    }

    public function test_production_refuses_a_mailer_that_sends_nothing(): void
    {
        $this->app->detectEnvironment(fn (): string => 'production');
        Config::set('mail.default', 'array');

        $this->expectException(RuntimeException::class);

        app(EnsureSafeProductionConfig::class)();
    }

    public function test_production_accepts_a_real_mailer(): void
    {
        $this->inProductionWithSmtp();

        app(EnsureSafeProductionConfig::class)();

        $this->addToAssertionCount(1);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function unsharedCacheStores(): array
    {
        return ['array' => ['array'], 'null' => ['null']];
    }

    #[DataProvider('unsharedCacheStores')]
    public function test_production_refuses_a_cache_that_the_php_processes_do_not_share(string $store): void
    {
        $this->inProductionWithSmtp();
        Config::set('cache.default', $store);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage("CACHE_STORE={$store}");

        app(EnsureSafeProductionConfig::class)();
    }

    #[DataProvider('sharedCacheStores')]
    public function test_production_accepts_a_cache_that_the_php_processes_share(string $store): void
    {
        $this->inProductionWithSmtp();
        Config::set('cache.default', $store);

        app(EnsureSafeProductionConfig::class)();

        $this->addToAssertionCount(1);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function sharedCacheStores(): array
    {
        return ['database' => ['database'], 'file' => ['file'], 'redis' => ['redis']];
    }

    public function test_production_accepts_the_private_documents_disk(): void
    {
        $this->inProductionWithSmtp();
        Config::set('documents.disk', 'documents');

        app(EnsureSafeProductionConfig::class)();

        $this->addToAssertionCount(1);
    }

    public function test_production_refuses_a_public_disk_for_documents(): void
    {
        $this->inProductionWithSmtp();
        Config::set('documents.disk', 'public');

        $this->expectException(RuntimeException::class);

        app(EnsureSafeProductionConfig::class)();
    }

    public function test_production_refuses_a_disk_served_over_http_for_documents(): void
    {
        $this->inProductionWithSmtp();
        Config::set('documents.disk', 'local');

        $this->expectException(RuntimeException::class);

        app(EnsureSafeProductionConfig::class)();
    }

    public function test_production_refuses_an_unknown_disk_for_documents(): void
    {
        $this->inProductionWithSmtp();
        Config::set('documents.disk', 'inexistant');

        $this->expectException(RuntimeException::class);

        app(EnsureSafeProductionConfig::class)();
    }

    public function test_production_refuses_a_documents_disk_stored_under_the_public_folder(): void
    {
        $this->inProductionWithSmtp();
        Config::set('filesystems.disks.piege', ['driver' => 'local', 'root' => public_path('documents')]);
        Config::set('documents.disk', 'piege');

        $this->expectException(RuntimeException::class);

        app(EnsureSafeProductionConfig::class)();
    }

    public function test_production_accepts_the_private_invoices_disk(): void
    {
        $this->inProductionWithSmtp();
        Config::set('billing.invoices.disk', 'invoices');

        app(EnsureSafeProductionConfig::class)();

        $this->addToAssertionCount(1);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function unsafeInvoiceDisks(): array
    {
        return [
            'disque public' => ['public'],
            'disque servi par HTTP' => ['local'],
            'disque inconnu' => ['inexistant'],
        ];
    }

    #[DataProvider('unsafeInvoiceDisks')]
    public function test_production_refuses_an_unsafe_disk_for_invoices(string $disk): void
    {
        $this->inProductionWithSmtp();
        Config::set('billing.invoices.disk', $disk);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('billing.invoices.disk');

        app(EnsureSafeProductionConfig::class)();
    }

    public function test_the_log_mailer_is_accepted_outside_production(): void
    {
        Config::set('mail.default', 'log');

        app(EnsureSafeProductionConfig::class)();

        $this->addToAssertionCount(1);
    }

    public function test_the_session_cookie_is_secure_by_default_in_production(): void
    {
        $config = $this->sessionConfigFor('production');

        $this->assertTrue($config['secure']);
        $this->assertTrue($config['http_only']);
        $this->assertSame('lax', $config['same_site']);
    }

    public function test_the_session_cookie_is_not_forced_secure_on_the_local_http_server(): void
    {
        $this->assertFalse($this->sessionConfigFor('local')['secure']);
    }

    public function test_the_remember_me_cookie_lasts_thirty_days(): void
    {
        $this->freezeSecond();
        $guard = Auth::guard('web');
        $this->assertInstanceOf(SessionGuard::class, $guard);

        $guard->login(User::factory()->create(), remember: true);

        $recaller = Cookie::queued($guard->getRecallerName());
        $this->assertNotNull($recaller, 'Aucun cookie « se souvenir de moi » émis.');
        $this->assertSame(now()->addDays(30)->getTimestamp(), $recaller->getExpiresTime());
    }

    public function test_production_accepts_ollama_for_generation_and_embeddings(): void
    {
        $this->inProductionWithSmtp();

        app(EnsureSafeProductionConfig::class)();

        $this->addToAssertionCount(1);
    }

    /**
     * @return array<string, array{string, mixed, string}>
     */
    public static function unsafeAiSettings(): array
    {
        return [
            'faux fournisseur de génération' => ['ai.llm.provider', 'fake', 'LLM_PROVIDER=fake est interdit en production'],
            'faux fournisseur d’embeddings' => ['ai.embeddings.provider', 'fake', 'EMBED_PROVIDER=fake est interdit en production'],
            'fournisseur inconnu' => ['ai.llm.provider', 'mistral', 'LLM_PROVIDER=mistral'],
            'adresse en /v1' => ['ai.embeddings.url', 'http://localhost:11434/v1', 'EMBED_API_URL'],
            'modèle manquant' => ['ai.llm.model', null, 'LLM_MODEL'],
            'dimension manquante' => ['ai.embeddings.dim', null, 'EMBED_DIM'],
            'keep_alive illisible' => ['ai.llm.keep_alive', 'abc', 'LLM_KEEP_ALIVE'],
            'adresse en /V1 majuscules' => ['ai.llm.url', 'http://localhost:11434/V1', 'LLM_API_URL'],
        ];
    }

    #[DataProvider('unsafeAiSettings')]
    public function test_production_refuses_an_incomplete_or_fake_ai_configuration(string $key, mixed $value, string $message): void
    {
        $this->inProductionWithSmtp();
        Config::set($key, $value);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage($message);

        app(EnsureSafeProductionConfig::class)();
    }

    public function test_the_fake_ai_provider_is_accepted_outside_production(): void
    {
        Config::set('ai.llm.provider', 'fake');
        Config::set('ai.embeddings.provider', 'fake');

        app(EnsureSafeProductionConfig::class)();

        $this->addToAssertionCount(1);
    }

    /**
     * Production avec un vrai mailer et une IA Ollama complète : seul le réglage testé peut faire échouer le contrôle.
     */
    private function inProductionWithSmtp(): void
    {
        $this->app->detectEnvironment(fn (): string => 'production');
        Config::set('mail.default', 'smtp');
        Config::set('cache.default', 'database');

        foreach (['llm' => 'llama3.2', 'embeddings' => 'nomic-embed-text'] as $block => $model) {
            Config::set("ai.{$block}.provider", 'ollama');
            Config::set("ai.{$block}.url", 'http://localhost:11434');
            Config::set("ai.{$block}.model", $model);
        }
    }

    /**
     * Relit config/session.php comme le ferait le serveur dans l'environnement donné.
     *
     * @return array<string, mixed>
     */
    private function sessionConfigFor(string $environment): array
    {
        $previous = $_SERVER['APP_ENV'] ?? 'testing';
        $_ENV['APP_ENV'] = $_SERVER['APP_ENV'] = $environment;
        putenv('APP_ENV='.$environment);

        try {
            return require config_path('session.php');
        } finally {
            $_ENV['APP_ENV'] = $_SERVER['APP_ENV'] = $previous;
            putenv('APP_ENV='.$previous);
        }
    }
}
