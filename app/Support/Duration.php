<?php

namespace App\Support;

/**
 * Affichage d'un délai d'attente en français : « 52 secondes », « 1 minute », « 9 minutes et 20 secondes ».
 * Un délai affiché en secondes seulement devient illisible au-delà d'une minute.
 */
final class Duration
{
    public static function format(int $seconds): string
    {
        $seconds = max(1, $seconds);
        $minutes = intdiv($seconds, 60);
        $remainder = $seconds % 60;

        if ($minutes === 0) {
            return self::plural($remainder, 'seconde');
        }

        if ($remainder === 0) {
            return self::plural($minutes, 'minute');
        }

        return self::plural($minutes, 'minute').' et '.self::plural($remainder, 'seconde');
    }

    private static function plural(int $count, string $unit): string
    {
        return $count.' '.$unit.($count > 1 ? 's' : '');
    }
}
