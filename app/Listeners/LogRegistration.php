<?php

namespace App\Listeners;

use App\Enums\ActivityAction;
use App\Services\ActivityLogger;
use Illuminate\Auth\Events\Registered;

/** Journalise la création d'un compte. */
class LogRegistration
{
    public function __construct(private ActivityLogger $activityLogger) {}

    public function handle(Registered $event): void
    {
        $this->activityLogger->record(ActivityAction::Register, $event->user);
    }
}
