<?php

namespace App\Console\Commands;

use App\Services\SubscriptionService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Renouvellement simulé des abonnements (planifié toutes les heures, routes/console.php) :
 * remet le quota mensuel à zéro, avance la période et crée l'achat du mois. Peut être
 * relancée sans risque : un abonnement déjà renouvelé n'est plus échu.
 */
#[Signature('billing:renew-subscriptions')]
#[Description('Renouvelle (simulation) les abonnements dont la période est terminée et expire les abonnements résiliés')]
class RenewSubscriptions extends Command
{
    public function handle(SubscriptionService $subscriptions): int
    {
        $renewed = $subscriptions->renewDue();

        $this->info(trans_choice(':count abonnement renouvelé.|:count abonnements renouvelés.', $renewed));

        return self::SUCCESS;
    }
}
