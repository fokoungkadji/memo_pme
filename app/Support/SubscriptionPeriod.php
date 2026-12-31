<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Fin d'une période d'abonnement. Le mois s'ajoute à la date de Paris (`app.display_timezone`), pas à
 * celle d'UTC : qui paie le 01/03 à 0 h 30 a un mois complet, alors qu'en UTC on est encore le 28/02.
 * Le résultat revient dans le fuseau reçu, celui de la base. Voir docs/facturation.md § 8.5.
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

    /**
     * Dernier jour entier d'accès, annoncé « inclus » dans l'application comme sur la facture :
     * la veille du jour où la période expire à Paris.
     */
    public static function lastDay(CarbonInterface $end): CarbonImmutable
    {
        return CarbonImmutable::instance($end)
            ->setTimezone((string) config('app.display_timezone'))
            ->subDay()
            ->setTimezone($end->getTimezone());
    }
}
