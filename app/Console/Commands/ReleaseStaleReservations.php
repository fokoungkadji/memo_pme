<?php

namespace App\Console\Commands;

use App\Services\CreditReservations;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Rend les requêtes réservées par des questions jamais terminées (processus tué, serveur
 * redémarré). Planifiée toutes les 10 minutes (routes/console.php) ; peut être relancée sans
 * risque : une réservation déjà réglée n'est jamais rendue deux fois.
 */
#[Signature('ai:release-stale-reservations')]
#[Description('Rend les requêtes réservées par des questions abandonnées')]
class ReleaseStaleReservations extends Command
{
    public function handle(CreditReservations $reservations): int
    {
        $released = $reservations->releaseStale();

        $this->info(trans_choice(':count réservation rendue.|:count réservations rendues.', $released));

        return self::SUCCESS;
    }
}
