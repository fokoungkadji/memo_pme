<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\VerifyEmailRequest;
use App\Models\User;
use App\Support\VerificationLinkToken;
use Illuminate\Auth\Events\Verified;
use Illuminate\Http\RedirectResponse;

/** Lien de validation de l'adresse email, utilisable sans être connecté (souvent ouvert sur un téléphone). */
class VerifyEmailController extends Controller
{
    /**
     * Valide l'adresse du compte visé par le lien, que l'on soit connecté ou non.
     * Signature, expiration, empreinte de l'adresse et jeton d'envoi sont contrôlés par
     * `signed` et `VerifyEmailRequest` ; un lien refusé est traité dans bootstrap/app.php.
     *
     * La session n'est jamais modifiée : un invité n'est PAS connecté (il est envoyé vers
     * la connexion), et un utilisateur connecté avec un autre compte le reste.
     */
    public function __invoke(VerifyEmailRequest $request, VerificationLinkToken $tokens): RedirectResponse
    {
        /** @var User|null $current */
        $current = $request->user();
        $linked = $request->linkedUser();
        // Même compte : on met à jour l'instance de la session, pour que la suite de la requête la voie validée.
        $owner = $current?->is($linked) ? $current : $linked;

        $alreadyVerified = $owner->hasVerifiedEmail() || ! $this->markAsVerified($owner);

        if (! $alreadyVerified) {
            event(new Verified($owner));
            $tokens->forget($owner);
        }

        return $this->redirectAfterVerification($current, $owner, $alreadyVerified);
    }

    /**
     * Validation atomique : deux ouvertures simultanées du lien (double clic, aperçu du
     * client mail) ne valident et ne journalisent qu'une fois.
     */
    private function markAsVerified(User $owner): bool
    {
        $now = now();
        $updated = User::query()
            ->whereKey($owner->getKey())
            ->whereNull('email_verified_at')
            ->update(['email_verified_at' => $now, 'updated_at' => $now]);

        $owner->refresh();

        return $updated === 1;
    }

    private function redirectAfterVerification(?User $current, User $owner, bool $alreadyVerified): RedirectResponse
    {
        if ($current === null) {
            return redirect()->route('login')
                ->with('status', __($alreadyVerified ? 'auth.email_already_verified' : 'auth.email_verified_guest'));
        }

        $isSameAccount = $current->is($owner);
        $message = match (true) {
            $alreadyVerified => 'auth.email_already_verified',
            $isSameAccount => 'auth.email_verified',
            default => 'auth.email_verified_other_account',
        };

        // Connecté avec un autre compte non validé : la page de vérification de SON compte
        // (le tableau de bord l'y renverrait, et le message serait perdu en route).
        $route = $isSameAccount || $current->hasVerifiedEmail() ? 'dashboard' : 'verification.notice';

        return redirect()->route($route)->with('status', __($message));
    }
}
