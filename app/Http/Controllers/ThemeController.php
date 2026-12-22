<?php

namespace App\Http\Controllers;

use App\Enums\Theme;
use App\Support\ThemePreference;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Enregistre le thème choisi dans un sélecteur (<x-theme-picker>), pour un invité
 * comme pour un utilisateur connecté.
 *
 * Avec JavaScript, le sélecteur applique le thème tout de suite et envoie le choix en
 * arrière-plan : réponse 204. Sans JavaScript, le formulaire est envoyé normalement :
 * retour sur la page d'origine, déjà rendue dans le nouveau thème.
 */
class ThemeController extends Controller
{
    public function __invoke(Request $request, ThemePreference $preference): Response|RedirectResponse
    {
        $returnUrl = $this->returnUrl($request);

        $validator = Validator::make($request->all(), [
            'theme' => ['required', 'string', Rule::enum(Theme::class)],
        ]);

        if ($validator->fails()) {
            throw (new ValidationException($validator))->redirectTo($returnUrl);
        }

        $preference->save($request, Theme::from($validator->validated()['theme']));

        return $request->expectsJson() ? response()->noContent() : redirect()->to($returnUrl);
    }

    /**
     * Page d'origine (en-tête Referer) seulement si elle a la même origine que la requête
     * (schéma, hôte et port) : un Referer venu d'ailleurs, même d'un autre port du même
     * serveur, ferait du formulaire une redirection ouverte.
     */
    private function returnUrl(Request $request): string
    {
        $referer = $request->headers->get('referer');
        $origin = $request->getSchemeAndHttpHost();

        if (is_string($referer) && ($referer === $origin || str_starts_with($referer, $origin.'/'))) {
            return $referer;
        }

        return route('home');
    }
}
