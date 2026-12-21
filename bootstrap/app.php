<?php

use App\Http\Middleware\EnsureAccountIsActive;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\SetNoReferrerPolicy;
use App\Livewire\Auth\VerifyEmail;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Foundation\Http\HealthCheck;
use Illuminate\Http\Request;
use Illuminate\Session\Middleware\AuthenticateSession;
use Illuminate\Support\Facades\Route;
use Livewire\Exceptions\MethodNotFoundException;
use Livewire\Exceptions\PropertyNotFoundException;
use Livewire\Exceptions\PublicPropertyNotFoundException;
use Livewire\Features\SupportComputed\CannotCallComputedDirectlyException;
use Livewire\Features\SupportLifecycleHooks\DirectlyCallingLifecycleHooksNotAllowedException;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Mechanisms\HandleComponents\CorruptComponentPayloadException;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\HttpException;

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

        // Lien de validation refusé (signature absente ou expirée, autre compte, ancienne adresse) :
        // retour à la page de vérification, qui l'explique et propose un nouvel email. Rien n'est validé.
        $exceptions->render(function (HttpException $e, Request $request) {
            if ($e->getStatusCode() === 403 && $request->routeIs('verification.verify') && $request->user() !== null) {
                return redirect()->route('verification.notice')->with(VerifyEmail::LINK_REFUSED_FLASH_KEY, true);
            }

            return null;
        });

        // Requêtes Livewire modifiées à la main : un refus HTTP (jamais journalisé par Laravel)
        // plutôt qu'une erreur 500 journalisée, sinon n'importe qui remplirait le journal.
        // Une empreinte invalide peut aussi venir d'une page restée ouverte trop longtemps : 419,
        // que Livewire traite comme une page expirée. Le reste ne vient que d'une requête forgée : 403.
        $exceptions->map(
            CorruptComponentPayloadException::class,
            fn (CorruptComponentPayloadException $e) => new HttpException(419, '', $e),
        );

        foreach ([
            CannotUpdateLockedPropertyException::class,
            MethodNotFoundException::class,
            PublicPropertyNotFoundException::class,
            PropertyNotFoundException::class,
            DirectlyCallingLifecycleHooksNotAllowedException::class,
            CannotCallComputedDirectlyException::class,
        ] as $forgedRequestException) {
            $exceptions->map($forgedRequestException, fn (Throwable $e) => new AccessDeniedHttpException('', $e));
        }
    })->create();
