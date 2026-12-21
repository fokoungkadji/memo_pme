<?php

namespace App\Listeners;

use App\Enums\ActivityAction;
use App\Livewire\Auth\Login;
use App\Services\ActivityLogger;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Support\Facades\Cache;

class LogLockout
{
    public function __construct(private ActivityLogger $activityLogger) {}

    /**
     * Journalise le verrouillage temporaire après trop d'échecs (l'événement ne porte aucun utilisateur).
     *
     * `Lockout` est émis à chaque requête tant que le blocage dure : on n'écrit qu'une ligne
     * par IP et par fenêtre, sinon un robot pourrait remplir la table.
     */
    public function handle(Lockout $event): void
    {
        $isFirstLockoutOfWindow = Cache::add(
            'activity-log:lockout:'.sha1((string) request()->ip()),
            true,
            Login::DECAY_SECONDS,
        );

        if ($isFirstLockoutOfWindow) {
            $this->activityLogger->record(ActivityAction::LoginLocked);
        }
    }
}
