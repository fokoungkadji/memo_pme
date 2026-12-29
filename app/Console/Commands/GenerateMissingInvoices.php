<?php

namespace App\Console\Commands;

use App\Enums\PaymentStatus;
use App\Jobs\GenerateInvoice;
use App\Models\Purchase;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Throwable;

/**
 * Rattrape les factures qui n'ont pas pu être générées (file arrêtée, PDF en échec, email non
 * parti), sans jamais créer de doublon : le job `GenerateInvoice` saute ce qui est déjà fait.
 * Planifiée toutes les 10 minutes (routes/console.php) ; à lancer à la main avec `--sync` pour
 * voir le résultat tout de suite.
 *
 * Sont repris : les achats payés sans facture, les factures sans PDF, celles dont l'email n'est
 * pas parti et celles dont le XML a échoué (jamais une facture émise sans XML pour une autre raison). Un achat payé depuis moins de cinq minutes est laissé à son job (option `--grace`).
 */
#[Signature('billing:generate-missing-invoices {--sync : Générer tout de suite, sans passer par la file} {--grace= : Minutes à attendre après le paiement avant de reprendre un achat}')]
#[Description('Génère les factures manquantes (achats payés sans facture, sans PDF, sans email envoyé ou dont le XML a échoué)')]
class GenerateMissingInvoices extends Command
{
    public function handle(): int
    {
        $query = $this->purchasesToComplete();
        $total = (clone $query)->count();

        if ($total === 0) {
            $this->info('Aucune facture à générer.');

            return self::SUCCESS;
        }

        $failed = 0;

        $query->orderBy('id')->chunkById(100, function (Collection $purchases) use (&$failed): void {
            foreach ($purchases as $purchase) {
                $failed += $this->generate($purchase) ? 0 : 1;
            }
        });

        $this->info(trans_choice(':count achat repris.|:count achats repris.', $total - $failed));

        if ($failed > 0) {
            $this->error(trans_choice(':count facture en échec : voir storage/logs.|:count factures en échec : voir storage/logs.', $failed));

            return self::FAILURE;
        }

        return self::SUCCESS;
    }

    /**
     * @return Builder<Purchase>
     */
    private function purchasesToComplete(): Builder
    {
        $grace = $this->option('grace') !== null
            ? max(0, (int) $this->option('grace'))
            : (int) config('billing.invoices.retry_grace_minutes');

        return Purchase::query()
            ->where('status', PaymentStatus::Paid->value)
            ->whereNotNull('user_id')
            ->where('paid_at', '<=', now()->subMinutes($grace))
            ->where(fn (Builder $query) => $query
                ->whereDoesntHave('invoice')
                ->orWhereHas('invoice', fn (Builder $invoice) => $invoice
                    ->whereNull('pdf_path')
                    ->orWhere(fn (Builder $email) => $email
                        ->whereNull('emailed_at')
                        ->where('email_attempts', '<', (int) config('billing.invoices.email_max_attempts')))
                    ->orWhere(fn (Builder $xml) => $xml
                        ->whereNull('xml_path')
                        ->whereNotNull('xml_failed_at')
                        ->where('xml_attempts', '<', (int) config('billing.invoices.xml_max_attempts')))));
    }

    /**
     * Lance le job d'un achat (dans la file, ou tout de suite avec `--sync`). Un échec n'arrête
     * pas les achats suivants : il est journalisé comme celui d'un job de la file.
     */
    private function generate(Purchase $purchase): bool
    {
        $job = new GenerateInvoice($purchase);

        try {
            if ($this->option('sync')) {
                dispatch_sync($job);
            } else {
                dispatch($job);
            }

            return true;
        } catch (Throwable $exception) {
            $job->failed($exception);

            return false;
        }
    }
}
