<?php

namespace App\Support;

use Carbon\CarbonInterface;

/**
 * Date relative d'une ligne de la liste des conversations : « à l'instant » sous une minute
 * (au lieu de « il y a 0 seconde », lu tel quel par les lecteurs d'écran), sinon la formule de Carbon.
 */
final class RelativeTime
{
    private const JUST_NOW_SECONDS = 60;

    public static function label(CarbonInterface $moment): string
    {
        if (abs($moment->diffInSeconds(now(), false)) < self::JUST_NOW_SECONDS) {
            return __('assistant.history.just_now');
        }

        return $moment->diffForHumans();
    }
}
