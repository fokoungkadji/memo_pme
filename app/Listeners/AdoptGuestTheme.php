<?php

namespace App\Listeners;

use App\Models\User;
use App\Support\ThemePreference;
use Illuminate\Auth\Events\Registered;

class AdoptGuestTheme
{
    public function __construct(private ThemePreference $themePreference) {}

    /**
     * Le compte qui vient d'être créé garde le thème choisi avant l'inscription.
     */
    public function handle(Registered $event): void
    {
        if ($event->user instanceof User) {
            $this->themePreference->adoptGuestChoice(request(), $event->user);
        }
    }
}
