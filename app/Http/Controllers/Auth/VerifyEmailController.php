<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\VerifyEmailRequest;
use App\Support\VerificationLinkToken;
use Illuminate\Http\RedirectResponse;

class VerifyEmailController extends Controller
{
    /**
     * Valide l'adresse de l'utilisateur connecté. La signature, l'expiration, l'identifiant
     * et l'empreinte de l'email sont contrôlés par `signed` et `VerifyEmailRequest`, qui exige aussi
     * le jeton du dernier email envoyé : un lien destiné à un autre compte, à une ancienne adresse
     * ou remplacé par un nouvel envoi est refusé (403).
     */
    public function __invoke(VerifyEmailRequest $request, VerificationLinkToken $tokens): RedirectResponse
    {
        if (! $request->user()->hasVerifiedEmail()) {
            $request->fulfill();
            $tokens->forget($request->user());
        }

        return redirect()->route('dashboard')->with('status', __('auth.email_verified'));
    }
}
