<?php

namespace App\Livewire\Auth;

use App\Livewire\Concerns\LimitsAttempts;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;
use Throwable;

/** Page d'attente d'un compte à l'adresse non validée : renvoi de l'email, avec une limite par compte. */
#[Layout('components.layouts.guest')]
#[Title('Vérifiez votre boîte mail')]
class VerifyEmail extends Component
{
    use LimitsAttempts;

    /**
     * Clé de session flash posée par la redirection d'un lien de validation refusé (bootstrap/app.php).
     */
    public const LINK_REFUSED_FLASH_KEY = 'verification_link_refused';

    private const MAX_RESENDS = 3;

    private const DECAY_SECONDS = 600;

    public bool $resent = false;

    /**
     * Vrai quand l'utilisateur arrive d'un lien de validation refusé (expiré, remplacé ou
     * destiné à un autre compte) : la page le dit, au lieu d'une erreur 403 sans issue.
     */
    #[Locked]
    public bool $linkWasRefused = false;

    public function mount(): void
    {
        if ($this->currentUser()->hasVerifiedEmail()) {
            $this->redirect(route('dashboard'));

            return;
        }

        // Flash pour un utilisateur connecté ; gardé jusqu'ici pour un invité qui a dû se connecter.
        $this->linkWasRefused = (bool) session()->pull(self::LINK_REFUSED_FLASH_KEY, false);
    }

    /**
     * Renvoie l'email de validation à l'utilisateur connecté, et à lui seul, avec une limite par compte.
     */
    public function resend(): void
    {
        $user = $this->currentUser();
        $this->resent = false;

        if ($user->hasVerifiedEmail()) {
            $this->redirect(route('dashboard'));

            return;
        }

        $limits = self::resendLimits($user);
        $this->throwIfTooManyAttempts($limits, 'resend');
        $this->hitLimits($limits);

        try {
            $user->sendEmailVerificationNotification();
        } catch (Throwable $exception) {
            report($exception);
            $this->addError('resend', __('auth.unexpected'));

            return;
        }

        $this->resent = true;
        $this->linkWasRefused = false;
    }

    public function render(): View
    {
        return view('livewire.auth.verify-email', ['email' => $this->currentUser()->email]);
    }

    /**
     * Limite commune à tous les envois d'email de validation d'un compte
     * (bouton « Renvoyer » et changement d'email du profil).
     *
     * @return list<array{key: string, max: int, decay: int}>
     */
    public static function resendLimits(User $user): array
    {
        return [['key' => 'verification-resend|'.$user->getKey(), 'max' => self::MAX_RESENDS, 'decay' => self::DECAY_SECONDS]];
    }

    private function currentUser(): User
    {
        /** @var User $user */
        $user = Auth::user();

        return $user;
    }
}
