<?php

namespace App\Listeners;

use App\Enums\ActivityAction;
use App\Services\ActivityLogger;
use Illuminate\Auth\Events\Login;
use Illuminate\Support\Facades\Auth;

/** Journalise la connexion. Les reconnexions automatiques par cookie « se souvenir de moi » sont ignorées. */
class LogSuccessfulLogin
{
    public function __construct(private ActivityLogger $activityLogger) {}

    public function handle(Login $event): void
    {
        if ($event->remember && Auth::guard($event->guard)->viaRemember()) {
            return;
        }

        $this->activityLogger->record(ActivityAction::Login, $event->user);
    }
}
