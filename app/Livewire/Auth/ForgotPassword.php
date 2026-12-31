<?php

namespace App\Livewire\Auth;

use App\Livewire\Concerns\LimitsAttempts;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/** Demande d'un lien de réinitialisation, sans jamais révéler si un compte existe pour l'adresse saisie. */
#[Layout('components.layouts.guest')]
#[Title('Mot de passe oublié')]
class ForgotPassword extends Component
{
    use LimitsAttempts;

    private const EMAIL_MAX_ATTEMPTS = 5;

    private const IP_MAX_ATTEMPTS = 20;

    private const DECAY_SECONDS = 600;

    public string $email = '';

    public bool $sent = false;

    /**
     * Demande un lien de réinitialisation. Le résultat affiché est toujours le même,
     * que le compte existe ou non (ou que le broker ait ralenti la demande) : l'envoi
     * se fait après la réponse, pour que le temps de réponse ne révèle rien non plus.
     */
    public function sendLink(): void
    {
        $this->sent = false;
        $this->email = Str::lower(trim($this->email));

        $this->validate(['email' => ['bail', 'required', 'string', 'max:'.User::EMAIL_MAX_LENGTH, 'email']]);

        $limits = $this->limits();
        $this->throwIfTooManyAttempts($limits, 'email');
        $this->hitLimits($limits);

        $email = $this->email;
        defer(fn () => Password::sendResetLink(['email' => $email]));

        $this->sent = true;
    }

    public function render(): View
    {
        return view('livewire.auth.forgot-password');
    }

    /**
     * @return list<array{key: string, max: int, decay: int}>
     */
    private function limits(): array
    {
        $ip = (string) request()->ip();

        return [
            ['key' => 'forgot-password-ip|'.$ip, 'max' => self::IP_MAX_ATTEMPTS, 'decay' => self::DECAY_SECONDS],
            ['key' => 'forgot-password-email|'.sha1($this->email.'|'.$ip), 'max' => self::EMAIL_MAX_ATTEMPTS, 'decay' => self::DECAY_SECONDS],
        ];
    }
}
