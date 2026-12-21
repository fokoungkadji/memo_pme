<?php

use App\Http\Middleware\EnsureAccountIsActive;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\SetNoReferrerPolicy;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Foundation\Http\HealthCheck;
use Illuminate\Http\Request;
use Illuminate\Session\Middleware\AuthenticateSession;
use Illuminate\Support\Facades\Route;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        // Route de supervision déclarée ici plutôt qu'avec `health:` pour lui donner une limite de débit.
        then: function (): void {
            Route::get('/up', HealthCheck::class)->middleware('throttle:60,1');
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Toutes les réponses, y compris les pages d'erreur et les requêtes Livewire.
        $middleware->append(SecurityHeaders::class);

        $middleware->preventRequestsDuringMaintenance(except: ['/up']);

        $middleware->alias([
            'active' => EnsureAccountIsActive::class,
            'auth.session' => AuthenticateSession::class,
            'no-referrer' => SetNoReferrerPolicy::class,
        ]);

        $middleware->redirectGuestsTo(fn () => route('login'));
        $middleware->redirectUsersTo(fn () => route('dashboard'));
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
