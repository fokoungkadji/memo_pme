<?php

namespace App\Providers;

use App\Http\Middleware\EnsureAccountIsActive;
use Illuminate\Session\Middleware\AuthenticateSession;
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
     * (changement de mot de passe) garderait l'accès à ses composants.
     */
    public function boot(): void
    {
        Livewire::addPersistentMiddleware([
            EnsureAccountIsActive::class,
            AuthenticateSession::class,
        ]);
    }
}
