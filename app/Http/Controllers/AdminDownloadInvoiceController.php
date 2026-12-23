<?php

namespace App\Http\Controllers;

use App\Enums\ActivityAction;
use App\Models\Invoice;
use App\Services\ActivityLogger;
use App\Services\InvoiceService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Téléchargement d'une facture depuis la liste des achats de l'espace d'administration.
 * Le Gate est redemandé ici en plus du middleware de la route. Chaque téléchargement est
 * journalisé (administrateur, IP, facture visée), mais seulement s'il aboutit : une facture
 * pas encore prête donne une 404 sans ligne dans le journal.
 */
class AdminDownloadInvoiceController extends Controller
{
    public function __invoke(Request $request, int $purchase, InvoiceService $invoices, ActivityLogger $activityLogger): StreamedResponse
    {
        Gate::authorize('access-admin');

        $invoice = Invoice::query()->where('purchase_id', $purchase)->firstOrFail();
        $response = $invoices->download($invoice);

        $activityLogger->record(ActivityAction::AdminInvoiceDownloaded, $request->user(), $invoice);

        return $response;
    }
}
