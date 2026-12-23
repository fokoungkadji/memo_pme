<?php

use App\Exceptions\ApiExceptionRenderer;
use App\Http\Controllers\HealthController;
use App\Http\Middleware\EnsureAccountIsActive;
use App\Http\Middleware\EnsureApiAccountIsUsable;
use App\Http\Middleware\LimitApiRequestsByIp;
use App\Http\Middleware\PreventPrivatePageCaching;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\SetNoReferrerPolicy;
use App\Livewire\Auth\Login;
use App\Livewire\Auth\VerifyEmail;
use App\Support\ThemePreference;
use Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Session\Middleware\AuthenticateSession;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\Http\Middleware\CheckAbilities;
use Livewire\Exceptions\MethodNotFoundException;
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
        api: __DIR__.'/../routes/api.php',
        apiPrefix: 'api/v1',
        commands: __DIR__.'/../routes/console.php',
        // Route de supervision déclarée ici plutôt qu'avec `health:` pour lui donner une limite de débit.
        then: function (): void {
            Route::get('/up', HealthController::class)->middleware('throttle:60,1');
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Toutes les réponses, y compris les pages d'erreur et les requêtes Livewire.
        $middleware->append(SecurityHeaders::class);

        $middleware->preventRequestsDuringMaintenance(except: ['/up']);

        // Préférence d'affichage de la barre latérale, écrite par le navigateur (resources/js/app.js) :
        // non chiffrée, et le layout ne compare la valeur qu'à '1' (jamais affichée).
        // Thème (App\Support\ThemePreference) : non chiffré pour être lu aussi sur une page 404
        // d'adresse inconnue, rendue hors du groupe `web` ; toute valeur hors de l'enum Theme est ignorée.
        $middleware->encryptCookies(except: ['sidebar', ThemePreference::COOKIE]);

        $middleware->alias([
            'active' => EnsureAccountIsActive::class,
            'api.account' => EnsureApiAccountIsUsable::class,
            'api.ip' => LimitApiRequestsByIp::class,
            'abilities' => CheckAbilities::class,
            'auth.session' => AuthenticateSession::class,
            'no-referrer' => SetNoReferrerPolicy::class,
            'no-store' => PreventPrivatePageCaching::class,
        ]);

        // Limite par IP de l'API : avant l'authentification, sinon un jeton faux n'est jamais compté.
        $middleware->prependToPriorityList(before: AuthenticatesRequests::class, prepend: LimitApiRequestsByIp::class);

        // Un invité qui lance une action (formulaire, requête Livewire) avait une session : elle a expiré
        // ou a été fermée dans un autre onglet. La page de connexion le lui dit (paramètre d'adresse,
        // qui survit au suivi de la redirection par fetch puis au rechargement par Livewire).
        // request() et non la requête reçue : Livewire rejoue les middlewares de la page sur une
        // copie en GET de son adresse, alors que la vraie requête est l'envoi (POST) de l'action.
        $middleware->redirectGuestsTo(fn () => in_array(request()->method(), ['GET', 'HEAD'], true)
            ? route('login')
            : route('login', ['session' => Login::SESSION_EXPIRED]));
        $middleware->redirectUsersTo(fn () => route('dashboard'));
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        // API REST : toutes les erreurs au format de l'API, sans trace ni message technique.
        $exceptions->render(new ApiExceptionRenderer);

        // Lien de validation refusé (signature absente, falsifiée ou expirée, ancienne adresse, lien
        // remplacé) : rien n'est validé. Connecté : la page de vérification l'explique et propose un
        // nouvel email. Invité : page de connexion avec l'explication, puis, une fois connecté, la même
        // page de vérification (adresse « intended » et indicateur gardé en session jusqu'à elle).
        $exceptions->render(function (HttpException $e, Request $request) {
            if ($e->getStatusCode() !== 403 || ! $request->routeIs('verification.verify')) {
                return null;
            }

            if ($request->user() !== null) {
                return redirect()->route('verification.notice')->with(VerifyEmail::LINK_REFUSED_FLASH_KEY, true);
            }

            $request->session()->put(VerifyEmail::LINK_REFUSED_FLASH_KEY, true);
            redirect()->setIntendedUrl(route('verification.notice'));

            return redirect()->route('login')->with('error', __('auth.verification_link_refused_guest'));
        });

        // Requêtes Livewire modifiées à la main : un refus HTTP (jamais journalisé par Laravel)
        // plutôt qu'une erreur 500 journalisée, sinon n'importe qui remplirait le journal.
        // Une empreinte invalide peut aussi venir d'une page restée ouverte trop longtemps : 419,
        // que Livewire traite comme une page expirée. Le reste ne vient que d'une requête forgée : 403.
        // Seulement sur la route de mise à jour Livewire : ailleurs (rendu d'une page, mount()),
        // l'exception est un bogue et doit rester une erreur rapportée.
        $isLivewireUpdate = fn (): bool => request()->route()?->named('*livewire.update') === true;

        $exceptions->map(
            CorruptComponentPayloadException::class,
            fn (CorruptComponentPayloadException $e) => $isLivewireUpdate() ? new HttpException(419, '', $e) : $e,
        );

        foreach ([
            CannotUpdateLockedPropertyException::class,
            MethodNotFoundException::class,
            PublicPropertyNotFoundException::class,
            DirectlyCallingLifecycleHooksNotAllowedException::class,
            CannotCallComputedDirectlyException::class,
        ] as $forgedRequestException) {
            $exceptions->map(
                $forgedRequestException,
                fn (Throwable $e) => $isLivewireUpdate() ? new AccessDeniedHttpException('', $e) : $e,
            );
        }
    })->create();
