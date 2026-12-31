<?php

namespace App\Services;

use App\Enums\ActivityAction;
use App\Enums\PaymentStatus;
use App\Exceptions\IncompleteInvoiceDataException;
use App\Exceptions\InconsistentInvoiceAmountsException;
use App\Models\Invoice;
use App\Models\Purchase;
use App\Notifications\InvoiceIssuedNotification;
use App\Services\EInvoice\CiiInvoiceWriter;
use App\Services\EInvoice\InvoicePdfRenderer;
use App\Support\InvoiceData;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/**
 * Émission des factures (docs/facturation.md § 12). L'émission ne produit que la ligne en base : le PDF et
 * l'email viennent ensuite (job `GenerateInvoice`). Un PDF qui échoue laisse donc une facture
 * valide, avec son numéro, et seul le fichier est refait.
 */
class InvoiceService
{
    public function __construct(
        private CiiInvoiceWriter $xmlWriter,
        private InvoicePdfRenderer $pdfRenderer,
    ) {}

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
        return $this->downloadFile($invoice->pdf_path, 'Facture-'.$invoice->number.'.pdf', 'application/pdf');
    }

    /**
     * Le XML de la facture électronique, seul (le même que celui joint au PDF Factur-X). Mêmes règles que
     * le PDF ; une facture sans XML (ancienne, sans adresse ou en échec) donne une 404.
     */
    public function downloadXml(Invoice $invoice): StreamedResponse
    {
        return $this->downloadFile($invoice->xml_path, 'Facture-'.$invoice->number.'.xml', 'application/xml');
    }

    private function downloadFile(?string $path, string $name, string $contentType): StreamedResponse
    {
        abort_if($path === null || ! $this->disk()->exists($path), 404);

        return $this->disk()->download($path, $name, ['Content-Type' => $contentType]);
    }

    /**
     * Fabrique le PDF depuis la copie figée de la facture et le range sur le disque privé.
     *
     * La première fois, c'est un PDF Factur-X accompagné de son XML si la facture le permet, un PDF
     * simple sinon : la facture électronique ne bloque jamais le PDF ni l'email. Un PDF perdu est refait
     * tel qu'il était : une facture émise sans XML reste un PDF simple.
     */
    public function renderPdf(Invoice $invoice): void
    {
        if ($invoice->pdf_path === null) {
            $this->renderFirstPdf($invoice);

            return;
        }

        $this->disk()->put($invoice->pdf_path, $this->rebuiltPdf($invoice));
    }

    /**
     * Refait les fichiers d'une facture disparus du disque, aux mêmes chemins et depuis la copie
     * figée. Aucun email n'est renvoyé. Retourne false si rien ne manquait.
     */
    public function restoreLostFiles(Invoice $invoice): bool
    {
        $isPdfLost = $invoice->pdf_path !== null && ! $this->disk()->exists($invoice->pdf_path);
        $isXmlLost = $invoice->xml_path !== null && ! $this->disk()->exists($invoice->xml_path);

        // Le PDF d'abord : si le XML ne peut pas être refait, un PDF simple le remplace quand même.
        if ($isPdfLost) {
            $this->renderPdf($invoice);
        }

        if ($isXmlLost) {
            $this->existingXml($invoice, (string) $invoice->xml_path);
        }

        return $isPdfLost || $isXmlLost;
    }

    /**
     * Rejoue le XML d'une facture dont la génération a échoué, jusqu'à `billing.invoices.xml_max_attempts`
     * essais. Le PDF, déjà remis au client, ne change pas. Un nouvel échec est journalisé, sans exception.
     */
    public function retryXml(Invoice $invoice): void
    {
        $invoice->refresh();
        $maxAttempts = (int) config('billing.invoices.xml_max_attempts');

        if ($invoice->xml_path !== null || $invoice->xml_failed_at === null || $invoice->xml_attempts >= $maxAttempts) {
            return;
        }

        try {
            $this->saveWithFiles($invoice, ['xml' => $this->xmlWriter->write($invoice->invoiceData())]);
        } catch (Throwable $exception) {
            $invoice->refresh()->forceFill(['xml_attempts' => $invoice->xml_attempts + 1])->save();
            $this->logXmlFailure($invoice, $exception);

            if ($invoice->xml_attempts >= $maxAttempts) {
                Log::error('Facture électronique abandonnée.', ['invoice_id' => $invoice->id, 'attempts' => $invoice->xml_attempts]);
            }
        }
    }

    private function renderFirstPdf(Invoice $invoice): void
    {
        $data = $invoice->invoiceData();
        $contents = [];
        $failure = [];

        try {
            $contents['xml'] = $this->xmlWriter->write($data);
            $contents['pdf'] = $this->pdfRenderer->facturX($data, $contents['xml']);
        } catch (IncompleteInvoiceDataException $exception) {
            // La copie figée ne sera jamais complétée : rien à rejouer.
            Log::warning('Facture électronique non produite : données manquantes.', [
                'invoice_id' => $invoice->id,
                'reason' => $exception->getMessage(),
            ]);
        } catch (Throwable $exception) {
            $this->logXmlFailure($invoice, $exception);
            $failure = ['xml_failed_at' => now(), 'xml_attempts' => 1];
        }

        $contents['pdf'] ??= $this->pdfRenderer->plain($data);

        $this->saveWithFiles($invoice, $contents, $failure);
    }

    /**
     * Range les fichiers, puis note leur chemin. Si une étape échoue, les fichiers déjà écrits sont
     * effacés : aucune facture ne les connaîtrait, et chaque nouvel essai en laisserait d'autres.
     *
     * @param  array<'pdf'|'xml', string>  $contents
     * @param  array<string, mixed>  $attributes
     */
    private function saveWithFiles(Invoice $invoice, array $contents, array $attributes = []): void
    {
        $paths = [];

        try {
            foreach ($contents as $extension => $content) {
                $path = $this->newPath($invoice->invoiceData(), $extension);
                $paths[$extension.'_path'] = $path;
                $this->disk()->put($path, $content);
            }

            $invoice->forceFill([...$attributes, ...$paths])->save();
        } catch (Throwable $exception) {
            // Une panne de l'effacement ne doit pas cacher la première erreur.
            rescue(fn (): bool => $this->disk()->delete(array_values($paths)));

            throw $exception;
        }
    }

    /**
     * `xml_failed_at` renseigné : le PDF remis au client était simple, même si le XML est venu ensuite.
     */
    private function rebuiltPdf(Invoice $invoice): string
    {
        $data = $invoice->invoiceData();

        if ($invoice->xml_path === null || $invoice->xml_failed_at !== null) {
            return $this->pdfRenderer->plain($data);
        }

        try {
            return $this->pdfRenderer->facturX($data, $this->existingXml($invoice, $invoice->xml_path));
        } catch (Throwable $exception) {
            $this->logXmlFailure($invoice, $exception);

            return $this->pdfRenderer->plain($data);
        }
    }

    /**
     * Le XML rangé sur le disque ; s'il a disparu lui aussi, il est refait depuis la copie figée.
     */
    private function existingXml(Invoice $invoice, string $path): string
    {
        if ($this->disk()->exists($path)) {
            return (string) $this->disk()->get($path);
        }

        $xml = $this->xmlWriter->write($invoice->invoiceData());
        $this->disk()->put($path, $xml);

        return $xml;
    }

    /**
     * Le nom du fichier est généré par le serveur (`<année>/<uuid>.<extension>`) : ni le numéro ni
     * rien de ce que l'utilisateur a saisi n'y entre.
     */
    private function newPath(InvoiceData $data, string $extension): string
    {
        return $data->issuedAt->timezone((string) config('app.display_timezone'))->year.'/'.Str::uuid()->toString().'.'.$extension;
    }

    /**
     * Le message d'une erreur inattendue peut citer une valeur de la facture : seul celui du refus sur les
     * montants, qui ne contient qu'un code de règle, est journalisé.
     */
    private function logXmlFailure(Invoice $invoice, Throwable $exception): void
    {
        Log::error('Facture électronique non produite.', [
            'invoice_id' => $invoice->id,
            'exception' => $exception::class,
            'reason' => $exception instanceof InconsistentInvoiceAmountsException ? $exception->getMessage() : null,
            'file' => $exception->getFile(),
            'line' => $exception->getLine(),
        ]);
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
            'exception' => $exception::class,
            'code' => (string) $exception->getCode(),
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
