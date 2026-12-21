<?php

namespace App\Providers;

use App\Http\Middleware\EnsureAccountIsActive;
use App\Models\User;
use App\Support\EnsureSafeProductionConfig;
use Illuminate\Auth\Middleware\Authenticate;
use Illuminate\Auth\Middleware\EnsureEmailIsVerified;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Session\Middleware\AuthenticateSession;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Livewire\Livewire;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Requêtes Livewire (actions des composants) par minute et par utilisateur
     * (ou par IP pour un visiteur). Les actions sensibles ont en plus leur propre limite.
     */
    private const int LIVEWIRE_REQUESTS_PER_MINUTE = 120;

    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     *
     * Livewire ne rejoue sur ses requêtes que les middlewares déclarés comme
     * persistants. Sans eux, un compte désactivé ou une session déconnectée
     * (changement de mot de passe) ou un email à revalider garderait l'accès à ses composants.
     */
    public function boot(): void
    {
        // Requêtes web seulement : Artisan doit pouvoir tourner avant que le .env soit
        // complet (composer install lance package:discover, APP_ENV vaut alors production).
        if (! $this->app->runningInConsole()) {
            app(EnsureSafeProductionConfig::class)();
        }

        // Limiteur nommé : un `throttle:6,1` sans nom partagerait son compteur avec celui du groupe de routes.
        RateLimiter::for('verification', fn (Request $request): Limit => Limit::perMinute(6)
            ->by('verification|'.($request->user()?->getAuthIdentifier() ?? $request->ip())));

        // Espace d'administration : réservé aux administrateurs dont le compte est actif.
        Gate::define('access-admin', fn (User $user): bool => $user->isActiveAdmin());

        $this->limitLivewireRequests();

        Livewire::addPersistentMiddleware([
            Authenticate::class,
            EnsureAccountIsActive::class,
            EnsureEmailIsVerified::class,
            AuthenticateSession::class,
        ]);
    }

    /**
     * La route de mise à jour de Livewire est déclarée par le paquet, hors du groupe
     * `throttle:60,1` de routes/web.php : on la redéclare avec une limite. Livewire
     * lui garde le groupe `web` (session, CSRF).
     */
    private function limitLivewireRequests(): void
    {
        RateLimiter::for('livewire', fn (Request $request): Limit => Limit::perMinute(self::LIVEWIRE_REQUESTS_PER_MINUTE)
            ->by('livewire|'.($request->user()?->getAuthIdentifier() ?? $request->ip())));

        Livewire::setUpdateRoute(fn (array $handle, string $path) => Route::post($path, $handle)
            ->middleware(['web', 'throttle:livewire']));
    }
}
