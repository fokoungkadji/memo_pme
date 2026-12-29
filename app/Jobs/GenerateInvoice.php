<?php

namespace App\Jobs;

use App\Models\Purchase;
use App\Services\InvoiceService;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Génère la facture d'un achat payé, en arrière-plan : numéro, PDF (Factur-X si
 * possible), puis email. Un XML en échec est rejoué par un passage suivant, après l'email.
 *
 * Chaque étape saute ce qui est déjà fait : le job peut donc tourner deux fois (événement reçu
 * deux fois, essai répété, commande de rattrapage) sans second numéro, second PDF ni second email.
 * Trois essais espacés ; au dernier échec, l'erreur est journalisée et l'utilisateur voit
 * « Facture en cours de préparation » jusqu'au passage de `billing:generate-missing-invoices`.
 *
 * Le job est unique par achat : tant qu'un job du même achat attend ou tourne, un second n'est pas
 * mis en file (le rattrapage ne peut pas empiler le même travail pendant qu'un worker est arrêté).
 */
class GenerateInvoice implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /**
     * Secondes d'attente avant le deuxième et le troisième essai.
     *
     * @var list<int>
     */
    public array $backoff = [10, 60];

    /**
     * Achat supprimé avant que le job ne tourne : rien à facturer.
     */
    public bool $deleteWhenMissingModels = true;

    /**
     * Durée maximale du verrou d'unicité (secondes) : s'il n'est pas libéré (worker tué), il expire.
     */
    public int $uniqueFor = 900;

    public function __construct(public Purchase $purchase) {}

    public function uniqueId(): string
    {
        return (string) $this->purchase->getKey();
    }

    public function handle(InvoiceService $invoices): void
    {
        $invoice = $invoices->issue($this->purchase);

        if ($invoice === null) {
            return;
        }

        $hasPdf = $invoice->pdf_path !== null && $invoices->disk()->exists($invoice->pdf_path);

        if (! $hasPdf) {
            $invoices->renderPdf($invoice);
        }

        $invoices->sendEmail($invoice->refresh());

        if ($hasPdf) {
            $invoices->retryXml($invoice);
        }
    }

    /**
     * Dernier échec : le détail technique va dans les logs, jamais à l'utilisateur.
     */
    public function failed(Throwable $exception): void
    {
        Log::error('Facture non générée.', [
            'purchase_id' => $this->purchase->id,
            'error' => $exception->getMessage(),
        ]);
    }
}
