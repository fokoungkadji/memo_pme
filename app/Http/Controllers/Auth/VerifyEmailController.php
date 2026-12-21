<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Foundation\Auth\EmailVerificationRequest;
use Illuminate\Http\RedirectResponse;

class VerifyEmailController extends Controller
{
    /**
     * Valide l'adresse de l'utilisateur connecté. La signature, l'expiration, l'identifiant
     * et l'empreinte de l'email sont contrôlés par `signed` et `EmailVerificationRequest` :
     * un lien destiné à un autre compte ou à une ancienne adresse est refusé (403).
     */
    public function __invoke(EmailVerificationRequest $request): RedirectResponse
    {
        if (! $request->user()->hasVerifiedEmail()) {
            $request->fulfill();
        }

        return redirect()->route('dashboard')->with('status', __('auth.email_verified'));
    }
}
