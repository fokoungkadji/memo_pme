<?php

namespace App\Http\Requests\Auth;

use App\Models\User;
use App\Support\VerificationLinkToken;
use Illuminate\Foundation\Http\FormRequest;
use LogicException;

/**
 * Lien de validation de l'email, ouvert avec ou sans session.
 *
 * Le compte visé est celui du lien, pas celui de la session : l'identifiant est couvert par
 * la signature (middleware `signed`, vérifié avant cette requête), il ne peut pas être changé.
 * Le lien est refusé (403) si le compte n'existe plus, si l'empreinte ne correspond pas à
 * l'adresse ACTUELLE (lien envoyé à une ancienne adresse), ou s'il ne porte pas le jeton du
 * dernier email envoyé (lien remplacé par un nouvel envoi). Un compte déjà validé n'est pas refusé.
 */
class VerifyEmailRequest extends FormRequest
{
    private ?User $linkedUser = null;

    public function authorize(): bool
    {
        $user = User::query()->find($this->route('id'));

        if (! $user instanceof User || ! hash_equals(sha1($user->getEmailForVerification()), (string) $this->route('hash'))) {
            return false;
        }

        $this->linkedUser = $user;

        // Compte déjà validé : rouvrir le lien est sans effet, on ne le refuse pas.
        if ($user->hasVerifiedEmail()) {
            return true;
        }

        return app(VerificationLinkToken::class)->matches($user, $this->query(VerificationLinkToken::QUERY_KEY));
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [];
    }

    /**
     * Compte visé par le lien (disponible une fois la requête autorisée).
     */
    public function linkedUser(): User
    {
        return $this->linkedUser ?? throw new LogicException('Lien de validation non autorisé.');
    }
}
