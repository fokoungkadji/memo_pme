<?php

namespace App\Notifications;

use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * Email de validation de l'adresse, en français. Le lien signé et son
 * expiration restent ceux de Laravel (`auth.verification.expire`).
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
            ->line(__('mail.verify.intro', ['app' => $app]))
            ->action(__('mail.verify.action'), $this->verificationUrl($notifiable))
            ->line(__('mail.verify.expiry', ['count' => config('auth.verification.expire', 60)]))
            ->line(__('mail.verify.ignore'))
            ->salutation(__('mail.salutation', ['app' => $app]));
    }
}
