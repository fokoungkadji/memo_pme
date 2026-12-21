<?php

namespace App\Listeners;

use App\Enums\ActivityAction;
use App\Services\ActivityLogger;
use Illuminate\Auth\Events\PasswordResetLinkSent;
use Illuminate\Contracts\Auth\Authenticatable;

class LogPasswordResetRequested
{
    public function __construct(private ActivityLogger $activityLogger) {}

    /**
     * Journalise l'envoi d'un lien de réinitialisation (seulement pour un compte existant : l'événement n'est pas émis sinon).
     */
    public function handle(PasswordResetLinkSent $event): void
    {
        $user = $event->user instanceof Authenticatable ? $event->user : null;

        $this->activityLogger->record(ActivityAction::PasswordResetRequested, $user);
    }
}
