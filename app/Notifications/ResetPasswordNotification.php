<?php

namespace App\Notifications;

use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * Email de réinitialisation du mot de passe, en français. Le jeton, son
 * expiration et son usage unique restent ceux du broker de Laravel.
 */
class ResetPasswordNotification extends ResetPassword
{
    /**
     * @param  mixed  $notifiable
     */
    public function toMail($notifiable): MailMessage
    {
        $app = config('app.name');
        $expire = config('auth.passwords.'.config('auth.defaults.passwords').'.expire');

        return (new MailMessage)
            ->subject(__('mail.reset.subject', ['app' => $app]))
            ->greeting(__('mail.greeting'))
            ->line(__('mail.reset.intro', ['app' => $app]))
            ->action(__('mail.reset.action'), $this->resetUrl($notifiable))
            ->line(__('mail.reset.expiry', ['count' => $expire]))
            ->line(__('mail.reset.ignore'))
            ->salutation(__('mail.salutation', ['app' => $app]));
    }
}
