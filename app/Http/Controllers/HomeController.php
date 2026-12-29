<?php

namespace App\Http\Controllers;

use App\Services\OfferCatalog;
use App\Support\ByteSize;
use App\Support\NumberFormat;
use Illuminate\Contracts\View\View;

/**
 * Page d'accueil publique : les offres, la limite de dépôt et les requêtes offertes
 * viennent de la configuration, jamais de la vue.
 */
class HomeController extends Controller
{
    public function __invoke(OfferCatalog $catalog): View
    {
        $freeRequests = (int) config('billing.free_requests');
        $periodMonths = (int) config('billing.subscription.period_months');

        return view('home', [
            'packs' => $catalog->packs(),
            'subscription' => $catalog->subscription(),
            'subscriptionPeriod' => $periodMonths === 1 ? 'par mois' : 'tous les '.NumberFormat::integer($periodMonths)."\u{00A0}mois",
            'freeRequestsLabel' => NumberFormat::integer($freeRequests)."\u{00A0}".($freeRequests > 1 ? 'requêtes offertes' : 'requête offerte'),
            'maxUploadSize' => ByteSize::format((int) config('documents.max_size_kb') * 1024),
        ]);
    }
}
