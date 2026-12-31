<?php

namespace App\Listeners;

use App\Enums\ActivityAction;
use App\Services\ActivityLogger;
use Illuminate\Auth\Events\Verified;
use Illuminate\Contracts\Auth\Authenticatable;

/** Journalise la validation de l'adresse email. */
class LogEmailVerified
{
    public function __construct(private ActivityLogger $activityLogger) {}

    public function handle(Verified $event): void
    {
        $user = $event->user instanceof Authenticatable ? $event->user : null;

        $this->activityLogger->record(ActivityAction::EmailVerified, $user);
    }
}
