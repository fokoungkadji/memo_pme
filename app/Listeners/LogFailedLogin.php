<?php

namespace App\Listeners;

use App\Enums\ActivityAction;
use App\Services\ActivityLogger;
use Illuminate\Auth\Events\Failed;

/** Journalise un échec de connexion. `$event->credentials` (qui peut contenir le mot de passe) n'est jamais lu. */
class LogFailedLogin
{
    public function __construct(private ActivityLogger $activityLogger) {}

    public function handle(Failed $event): void
    {
        $this->activityLogger->record(ActivityAction::LoginFailed, $event->user);
    }
}
