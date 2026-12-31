<?php

namespace App\Listeners;

use App\Enums\ActivityAction;
use App\Services\ActivityLogger;
use Illuminate\Auth\Events\PasswordReset;

/** Journalise la réinitialisation du mot de passe. */
class LogPasswordReset
{
    public function __construct(private ActivityLogger $activityLogger) {}

    public function handle(PasswordReset $event): void
    {
        $this->activityLogger->record(ActivityAction::PasswordReset, $event->user);
    }
}
