<?php

namespace App\Services;

use App\Enums\ActivityAction;
use App\Enums\PaymentStatus;
use App\Models\Invoice;
use App\Models\Purchase;
use App\Notifications\InvoiceIssuedNotification;
use App\Support\InvoiceData;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/**
 * Émission des factures (tâche 16). L'émission ne produit que la ligne en base : le PDF et
 * l'email viennent ensuite (job `GenerateInvoice`). Un PDF qui échoue laisse donc une facture
 * valide, avec son numéro, et seul le fichier est refait.
 */
class InvoiceService
{
    /**
     * Émet la facture d'un achat payé, une seule fois : un deuxième appel (événement reçu
     * deux fois, commande de rattrapage) retourne la facture déjà émise.
     *
     * Retourne null si l'achat n'est pas payé ou n'a plus de compte : aucun numéro n'est consommé.
     *
     * Tout se passe sous le verrou de la ligne `purchases` (une seule facture par achat) puis sous
     * celui du compteur de l'année (numéros continus). Si une étape échoue, la transaction annule
     * le compteur avec le reste : aucun numéro n'est perdu.
     */
    public function issue(Purchase $purchase): ?Invoice
    {
        return DB::transaction(function () use ($purchase): ?Invoice {
            $locked = Purchase::query()->whereKey($purchase->getKey())->lockForUpdate()->first();

            if ($locked === null || $locked->status !== PaymentStatus::Paid || $locked->user_id === null) {
                return null;
            }

            $existing = Invoice::query()->where('purchase_id', $locked->id)->first();

            if ($existing !== null) {
                return $existing;
            }

            $issuedAt = now();
            $year = (int) $issuedAt->copy()->timezone((string) config('app.display_timezone'))->year;
            $number = $this->nextNumber($year);
            $data = InvoiceData::fromPurchase($locked, $number, $issuedAt);

            $invoice = new Invoice;
            $invoice->forceFill([
                'purchase_id' => $locked->id,
                'number' => $number,
                'issued_at' => $issuedAt,
                'subtotal_cents' => $data->amounts->subtotalCents,
                'vat_cents' => $data->amounts->vatCents,
                'total_cents' => $data->amounts->totalCents,
                'vat_rate_bp' => $data->amounts->vatRateBasisPoints,
                'currency' => $data->currency,
                'data' => $data->toArray(),
            ])->save();

            return $invoice;
        });
    }

    /**
     * Le disque privé des factures (jamais servi par HTTP).
     */
    public function disk(): FilesystemAdapter
    {
        /** @var FilesystemAdapter $disk */
        $disk = Storage::disk((string) config('billing.invoices.disk'));

        return $disk;
    }

    /**
     * Le PDF à télécharger, sous un nom lisible (« Facture-MEMO-2026-000001.pdf »). Le droit
     * d'accès est contrôlé par l'appelant avant : cette méthode ne vérifie que le fichier.
     * Une facture dont le PDF n'est pas encore prêt, ou dont le fichier a disparu, donne une 404.
     */
    public function download(Invoice $invoice): StreamedResponse
    {
        $path = $invoice->pdf_path;

        abort_if($path === null || ! $this->disk()->exists($path), 404);

        return $this->disk()->download($path, 'Facture-'.$invoice->number.'.pdf', ['Content-Type' => 'application/pdf']);
    }

    /**
     * Fabrique le PDF depuis la copie figée de la facture et le range sur le disque privé.
     *
     * Le nom du fichier est généré par le serveur (`<année>/<uuid>.pdf`) : ni le numéro ni rien
     * de ce que l'utilisateur a saisi n'y entre. Refaire le PDF réécrit le même fichier.
     */
    public function renderPdf(Invoice $invoice): void
    {
        $data = $invoice->invoiceData();

        $output = Pdf::loadView('pdf.invoice', ['invoice' => $data])
            ->setPaper('a4')
            ->setOption([
                'defaultFont' => 'DejaVu Sans',
                // Sans cela, la police est embarquée en entier : près de 900 Ko par facture.
                'isFontSubsettingEnabled' => true,
                'isRemoteEnabled' => false,
                'isPhpEnabled' => false,
            ])
            ->output();

        $path = $invoice->pdf_path
            ?? $data->issuedAt->timezone((string) config('app.display_timezone'))->year.'/'.Str::uuid()->toString().'.pdf';

        $this->disk()->put($path, $output);

        if ($invoice->pdf_path !== $path) {
            $invoice->forceFill(['pdf_path' => $path])->save();
        }
    }

    /**
     * Envoie la facture par email, une seule fois. L'envoi est « réservé » d'abord (`emailed_at`, dans une
     * courte transaction sous verrou), puis fait hors transaction : le serveur SMTP ne tient pas le verrou,
     * et une panne après l'envoi ne provoque pas de second email.
     *
     * Si l'envoi échoue, la réservation est retirée et l'essai est compté (`email_attempts`) : le job
     * (nouvel essai) ou la commande de rattrapage recommence. Au nombre maximal d'essais
     * (`billing.invoices.email_max_attempts`), l'envoi est abandonné : erreur dans les logs et dans le
     * journal de l'administration, sans nouvelle exception ; la facture reste téléchargeable.
     *
     * Rien n'est envoyé tant que le PDF n'existe pas, ni si le compte a été supprimé.
     */
    public function sendEmail(Invoice $invoice): void
    {
        $maxAttempts = (int) config('billing.invoices.email_max_attempts');

        $locked = DB::transaction(function () use ($invoice, $maxAttempts): ?Invoice {
            $locked = Invoice::query()->whereKey($invoice->getKey())->lockForUpdate()->first();

            if ($locked === null || $locked->emailed_at !== null || $locked->pdf_path === null || $locked->email_attempts >= $maxAttempts) {
                return null;
            }

            if ($locked->purchase?->user === null) {
                return null;
            }

            $locked->forceFill(['emailed_at' => now()])->save();

            return $locked;
        });

        if ($locked === null) {
            return;
        }

        try {
            $locked->purchase?->user?->notify(new InvoiceIssuedNotification($locked));
        } catch (Throwable $exception) {
            $this->recordFailedEmail($locked, $exception, $maxAttempts);

            if ($locked->email_attempts < $maxAttempts) {
                throw $exception;
            }
        }
    }

    /**
     * Retire la réservation et compte l'essai ; au dernier essai, journalise l'abandon.
     */
    private function recordFailedEmail(Invoice $invoice, Throwable $exception, int $maxAttempts): void
    {
        Invoice::query()->whereKey($invoice->getKey())->update([
            'emailed_at' => null,
            'email_attempts' => DB::raw('email_attempts + 1'),
        ]);

        $invoice->refresh();

        if ($invoice->email_attempts < $maxAttempts) {
            return;
        }

        Log::error('Email de facture abandonné.', [
            'invoice_id' => $invoice->id,
            'purchase_id' => $invoice->purchase_id,
            'attempts' => $invoice->email_attempts,
            'error' => $exception->getMessage(),
        ]);

        app(ActivityLogger::class)->record(ActivityAction::InvoiceEmailAbandoned, $invoice->purchase?->user, $invoice);
    }

    /**
     * Numéro suivant de l'année : « MEMO-2026-000001 ». Une seule instruction crée ou incrémente
     * la ligne du compteur et en prend le verrou jusqu'à la fin de la transaction : deux émissions
     * simultanées se mettent en file, sans interblocage ni doublon.
     */
    private function nextNumber(int $year): string
    {
        DB::statement(
            'INSERT INTO invoice_sequences (year, last_number) VALUES (?, 1) ON DUPLICATE KEY UPDATE last_number = last_number + 1',
            [$year],
        );

        $number = (int) DB::table('invoice_sequences')->where('year', $year)->lockForUpdate()->value('last_number');

        return sprintf('%s-%d-%06d', (string) config('billing.invoices.prefix'), $year, $number);
    }
}
