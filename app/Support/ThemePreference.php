<?php

namespace App\Support;

use App\Enums\Theme;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cookie;
use Throwable;

/**
 * Thème de l'interface : lu pour rendre chaque page dans le bon thème (layouts),
 * écrit par ThemeController.
 *
 * Utilisateur connecté : le choix de son compte (users.theme) l'emporte. Invité : le
 * cookie `theme`, non chiffré (bootstrap/app.php), dont toute valeur inconnue est ignorée.
 * Sans choix valide : System (le navigateur suit le réglage de l'appareil).
 */
class ThemePreference
{
    public const string COOKIE = 'theme';

    /** Le cookie dure un an. */
    public const int COOKIE_MINUTES = 60 * 24 * 365;

    /** Limite de débit de POST /theme, par utilisateur ou par IP (AppServiceProvider). */
    public const int UPDATES_PER_MINUTE = 30;

    public function for(Request $request): Theme
    {
        // Une page d'erreur peut être rendue avant le démarrage de la session : on ne lit
        // alors que le cookie, sans réveiller le garde d'authentification.
        $user = $request->hasSession() ? $request->user() : null;

        if ($user instanceof User) {
            return $user->theme;
        }

        return $this->guestChoice($request) ?? Theme::System;
    }

    /**
     * Thème d'une page d'erreur : elle peut être rendue parce que la base ou les sessions ne
     * répondent plus. Elle ne lit donc jamais le compte en base : seulement l'utilisateur que la
     * requête a déjà chargé (une 403 par exemple), sinon le cookie.
     */
    public function forErrorPage(Request $request): Theme
    {
        try {
            $user = Auth::guard()->hasUser() ? Auth::guard()->user() : null;
        } catch (Throwable) {
            $user = null;
        }

        if ($user instanceof User) {
            return $user->theme;
        }

        return $this->guestChoice($request) ?? Theme::System;
    }

    /**
     * Nouveau compte : il reprend le thème choisi comme invité (sur la page d'inscription
     * par exemple). Un compte existant n'est jamais modifié ainsi : à la connexion, le
     * choix du compte l'emporte sur le cookie.
     */
    public function adoptGuestChoice(Request $request, User $user): void
    {
        $guestChoice = $this->guestChoice($request);

        if ($guestChoice === null || $user->theme !== Theme::System) {
            return;
        }

        $user->forceFill(['theme' => $guestChoice])->save();
    }

    /**
     * Valeur valide du cookie `theme`, ou null (absent ou inconnu).
     */
    private function guestChoice(Request $request): ?Theme
    {
        $cookie = $request->cookie(self::COOKIE);

        return is_string($cookie) ? Theme::tryFrom($cookie) : null;
    }

    /**
     * Enregistre le choix dans le compte (s'il y a un utilisateur connecté) et dans le
     * cookie : la page de connexion garde ainsi le thème après une déconnexion.
     *
     * Cookie lisible par JavaScript (pas HttpOnly) : sur une page d'erreur, sans session, le
     * sélecteur l'écrit lui-même (resources/js/app.js). Il ne contient qu'un nom de thème.
     */
    public function save(Request $request, Theme $theme): void
    {
        $user = $request->user();

        if ($user instanceof User) {
            $user->forceFill(['theme' => $theme])->save();
        }

        Cookie::queue(self::COOKIE, $theme->value, self::COOKIE_MINUTES, httpOnly: false);
    }
}
