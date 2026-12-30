<?php

namespace App\Notifications;

use Carbon\CarbonInterface;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Alerte envoyée à l'ancienne adresse après un changement d'email. Elle donne seulement
 * la date : ni la nouvelle adresse (elle pourrait appartenir à un tiers), ni lien
 * d'annulation (un lien dans un email serait une cible de hameçonnage).
 */
class EmailChangedNotification extends Notification
{
    public function __construct(public readonly CarbonInterface $changedAt) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $app = config('app.name');
        $date = $this->changedAt->copy()
            ->timezone(config('app.display_timezone'))
            ->format('d/m/Y à H:i');

        return (new MailMessage)
            ->subject(__('mail.email_changed.subject', ['app' => $app]))
            ->greeting(__('mail.greeting'))
            ->line(__('mail.email_changed.intro', ['app' => $app, 'date' => $date]))
            ->line(__('mail.email_changed.warning', ['app' => $app, 'email' => config('legal.contact_email')]))
            ->salutation(__('mail.salutation', ['app' => $app]));
    }
}
