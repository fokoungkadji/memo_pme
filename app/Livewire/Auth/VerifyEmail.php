<?php

namespace App\Livewire\Auth;

use App\Livewire\Concerns\LimitsAttempts;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Throwable;

#[Layout('components.layouts.guest')]
#[Title('Vérifiez votre boîte mail')]
class VerifyEmail extends Component
{
    use LimitsAttempts;

    private const MAX_RESENDS = 3;

    private const DECAY_SECONDS = 600;

    public bool $resent = false;

    public function mount(): void
    {
        if ($this->currentUser()->hasVerifiedEmail()) {
            $this->redirect(route('dashboard'));
        }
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
    }

    public function render(): View
    {
        return view('livewire.auth.verify-email', ['email' => $this->currentUser()->email]);
    }

    /**
     * Limite commune à tous les envois d'email de validation d'un compte
     * (bouton « Renvoyer » et changement d'email du profil).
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
