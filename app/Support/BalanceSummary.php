<?php

namespace App\Support;

use App\Models\Subscription;
use App\Models\User;

/**
 * Les lignes de solde montrées dans la barre latérale (« 0 requête achetée », « 9 requêtes offertes »…).
 *
 * Une seule source pour la page à son chargement (layout) et pour la mise à jour en direct après une
 * réponse du chat (événement navigateur `balance-updated`, lu par `resources/js/app.js`).
 */
final class BalanceSummary
{
    /**
     * Soldes déjà dans le modèle de l'utilisateur ; seul le quota d'abonnement demande une requête.
     *
     * @return list<string>
     */
    public static function lines(?User $user): array
    {
        $subscriptionRequests = $user === null
            ? 0
            : (int) Subscription::query()->usable()->where('user_id', $user->id)->value('requests_left');

        $purchased = $user === null ? 0 : (int) $user->credits_balance;
        $free = $user === null ? 0 : (int) $user->free_requests_left;

        return array_values(array_filter([
            trans_choice(':count requête achetée|:count requêtes achetées', $purchased, ['count' => NumberFormat::integer($purchased)]),
            trans_choice(':count requête offerte|:count requêtes offertes', $free, ['count' => NumberFormat::integer($free)]),
            $subscriptionRequests > 0
                ? trans_choice(':count requête d’abonnement|:count requêtes d’abonnement', $subscriptionRequests, ['count' => NumberFormat::integer($subscriptionRequests)])
                : null,
        ]));
    }
}
