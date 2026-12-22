<?php

namespace App\Http\Requests\Auth;

use App\Support\VerificationLinkToken;
use Illuminate\Foundation\Auth\EmailVerificationRequest;

/**
 * Comme la requête de Laravel, et le lien doit porter le jeton du dernier email envoyé :
 * un lien plus ancien (remplacé par un nouvel envoi) est refusé.
 */
class VerifyEmailRequest extends EmailVerificationRequest
{
    public function authorize(): bool
    {
        if (! parent::authorize()) {
            return false;
        }

        // Compte déjà validé : rouvrir le lien est sans effet, on ne le refuse pas.
        if ($this->user()->hasVerifiedEmail()) {
            return true;
        }

        return app(VerificationLinkToken::class)->matches(
            $this->user(),
            $this->query(VerificationLinkToken::QUERY_KEY),
        );
    }
}
