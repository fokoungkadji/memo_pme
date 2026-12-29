<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Fin d'une période d'abonnement. Le mois s'ajoute à la date de Paris (`app.display_timezone`), pas à
 * celle d'UTC : qui paie le 01/03 à 0 h 30 a un mois complet, alors qu'en UTC on est encore le 28/02.
 * Le résultat revient dans le fuseau reçu, celui de la base.
 */
final class SubscriptionPeriod
{
    public static function endFrom(CarbonInterface $start): CarbonImmutable
    {
        return CarbonImmutable::instance($start)
            ->setTimezone((string) config('app.display_timezone'))
            ->addMonthsNoOverflow((int) config('billing.subscription.period_months'))
            ->setTimezone($start->getTimezone());
    }
}
