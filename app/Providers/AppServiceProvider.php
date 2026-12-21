<?php

namespace App\Providers;

use App\Http\Middleware\EnsureAccountIsActive;
use Illuminate\Auth\Middleware\Authenticate;
use Illuminate\Auth\Middleware\EnsureEmailIsVerified;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Session\Middleware\AuthenticateSession;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Livewire\Livewire;

class AppServiceProvider extends ServiceProvider
{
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
        // Limiteur nommé : un `throttle:6,1` sans nom partagerait son compteur avec celui du groupe de routes.
        RateLimiter::for('verification', fn (Request $request): Limit => Limit::perMinute(6)
            ->by('verification|'.($request->user()?->getAuthIdentifier() ?? $request->ip())));

        Livewire::addPersistentMiddleware([
            Authenticate::class,
            EnsureAccountIsActive::class,
            EnsureEmailIsVerified::class,
            AuthenticateSession::class,
        ]);
    }
}
