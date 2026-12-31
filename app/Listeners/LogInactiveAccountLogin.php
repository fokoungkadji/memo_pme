<?php

namespace App\Listeners;

use App\Enums\ActivityAction;
use App\Events\InactiveAccountLoginAttempted;
use App\Services\ActivityLogger;

/** Journalise une connexion refusée parce que le compte est désactivé. */
class LogInactiveAccountLogin
{
    public function __construct(private ActivityLogger $activityLogger) {}

    public function handle(InactiveAccountLoginAttempted $event): void
    {
        $this->activityLogger->record(ActivityAction::LoginInactive, $event->user);
    }
}
