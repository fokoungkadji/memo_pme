<?php

namespace App\Http\Controllers;

use App\Services\OfferCatalog;
use App\Support\ByteSize;
use Illuminate\Contracts\View\View;

/**
 * Page d'accueil publique : les offres, la limite de dépôt et les requêtes offertes
 * viennent de la configuration, jamais de la vue.
 */
class HomeController extends Controller
{
    public function __invoke(OfferCatalog $catalog): View
    {
        return view('home', [
            'packs' => $catalog->packs(),
            'subscription' => $catalog->subscription(),
            'subscriptionPeriod' => $catalog->subscriptionPeriodLabel(),
            'freeRequestsLabel' => $catalog->freeRequestsLabel(),
            'maxUploadSize' => ByteSize::format((int) config('documents.max_size_kb') * 1024),
        ]);
    }
}
