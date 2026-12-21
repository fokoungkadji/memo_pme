<?php

namespace Tests\Feature\Security;

use App\Models\User;
use App\Support\EnsureSafeProductionConfig;
use Illuminate\Auth\SessionGuard;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Cookie;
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
        $this->app->detectEnvironment(fn (): string => 'production');
        Config::set('mail.default', 'smtp');

        app(EnsureSafeProductionConfig::class)();

        $this->addToAssertionCount(1);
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
