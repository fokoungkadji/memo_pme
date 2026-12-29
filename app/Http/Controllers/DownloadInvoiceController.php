<?php

namespace App\Http\Controllers;

use App\Models\Invoice;
use App\Models\User;
use App\Services\InvoiceService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Téléchargement de la facture d'un achat (PDF, ou XML seul), seule porte de sortie du disque privé pour un client.
 * L'achat est chargé par la relation de l'utilisateur connecté : celui d'un autre compte (admin
 * compris) donne la même 404 qu'un achat inexistant. La PurchasePolicy est ensuite contrôlée
 * (compte désactivé) avant toute lecture.
 */
class DownloadInvoiceController extends Controller
{
    public function __invoke(Request $request, int $purchase, InvoiceService $invoices): StreamedResponse
    {
        return $invoices->download($this->ownedInvoice($request, $purchase));
    }

    public function xml(Request $request, int $purchase, InvoiceService $invoices): StreamedResponse
    {
        return $invoices->downloadXml($this->ownedInvoice($request, $purchase));
    }

    private function ownedInvoice(Request $request, int $purchase): Invoice
    {
        /** @var User $user */
        $user = $request->user();
        $owned = $user->purchases()->findOrFail($purchase);
        Gate::authorize('view', $owned);

        $invoice = $owned->invoice;
        abort_if($invoice === null, 404);

        return $invoice;
    }
}
