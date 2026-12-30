<?php

namespace App\Notifications;

use App\Enums\ActivityAction;
use App\Models\ActivityLog;
use App\Models\User;
use App\Support\VerificationLinkToken;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\URL;

/**
 * Email de validation de l'adresse, en français. Le lien est signé par
 * Laravel (`auth.verification.expire`) et porte le jeton du dernier envoi : un nouvel
 * email rend les liens précédents inutilisables (voir `VerificationLinkToken`).
 */
class VerifyEmailNotification extends VerifyEmail
{
    /**
     * @param  mixed  $notifiable
     */
    public function toMail($notifiable): MailMessage
    {
        $app = config('app.name');

        return (new MailMessage)
            ->subject(__('mail.verify.subject', ['app' => $app]))
            ->greeting(__('mail.greeting'))
            ->line(__($this->hasChangedAddress($notifiable) ? 'mail.verify.intro_changed' : 'mail.verify.intro', ['app' => $app]))
            ->action(__('mail.verify.action'), $this->verificationUrl($notifiable))
            ->line(__('mail.verify.expiry', ['count' => config('auth.verification.expire', 60)]))
            ->line(__('mail.verify.ignore'))
            ->salutation(__('mail.salutation', ['app' => $app]));
    }

    /**
     * Le journal dit si l'adresse de ce compte a déjà été changée : la réponse vaut aussi pour
     * un email redemandé plus tard.
     */
    private function hasChangedAddress(User $user): bool
    {
        return ActivityLog::query()
            ->where('user_id', $user->getKey())
            ->where('action', ActivityAction::EmailChanged)
            ->exists();
    }

    /**
     * @param  mixed  $notifiable
     */
    protected function verificationUrl($notifiable): string
    {
        return URL::temporarySignedRoute(
            'verification.verify',
            Carbon::now()->addMinutes((int) config('auth.verification.expire', 60)),
            [
                'id' => $notifiable->getKey(),
                'hash' => sha1($notifiable->getEmailForVerification()),
                VerificationLinkToken::QUERY_KEY => app(VerificationLinkToken::class)->issue($notifiable),
            ],
        );
    }
}
