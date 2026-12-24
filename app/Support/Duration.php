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

    /**
     * Estimation arrondie à la minute (« environ 2 minutes ») : une précision à la seconde
     * serait trompeuse pour un temps restant.
     */
    public static function approximate(int $seconds): string
    {
        if ($seconds < 60) {
            return 'moins d’une minute';
        }

        return 'environ '.self::plural((int) round($seconds / 60), 'minute');
    }

    private static function plural(int $count, string $unit): string
    {
        return $count.' '.$unit.($count > 1 ? 's' : '');
    }
}
