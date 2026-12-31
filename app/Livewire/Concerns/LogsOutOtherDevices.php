<?php

namespace App\Livewire\Concerns;

use Illuminate\Support\Facades\Auth;

/** Déconnexion des autres sessions depuis un composant Livewire, sans perdre la session courante. */
trait LogsOutOtherDevices
{
    /**
     * Déconnecte les autres sessions de l'utilisateur et garde celle-ci ouverte.
     *
     * Livewire rejoue les middlewares persistants avant l'action du composant :
     * `AuthenticateSession` ne peut donc pas enregistrer lui-même, après la
     * réponse, l'empreinte du nouveau mot de passe. Sans l'écrire ici, la
     * session courante serait déconnectée à la page suivante.
     */
    protected function logoutOtherDevicesKeepingThisOne(string $plainPassword): void
    {
        $guard = Auth::guard('web');

        $guard->logoutOtherDevices($plainPassword);

        session()->put(
            'password_hash_web',
            $guard->hashPasswordForCookie($guard->user()?->getAuthPassword()),
        );
    }
}
