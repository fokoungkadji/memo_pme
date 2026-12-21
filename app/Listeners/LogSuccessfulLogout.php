<?php

namespace App\Listeners;

use App\Enums\ActivityAction;
use App\Services\ActivityLogger;
use Illuminate\Auth\Events\Logout;
use Illuminate\Database\Eloquent\Model;

class LogSuccessfulLogout
{
    public function __construct(private ActivityLogger $activityLogger) {}

    /**
     * Journalise la déconnexion. Un compte déjà supprimé est ignoré : son `user_id` violerait la clé étrangère.
     */
    public function handle(Logout $event): void
    {
        if (! $event->user instanceof Model || ! $event->user->exists) {
            return;
        }

        $this->activityLogger->record(ActivityAction::Logout, $event->user);
    }
}
