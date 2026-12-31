<?php

namespace App\Console\Commands;

use App\Console\Commands\Concerns\SelectsDemoAccount;
use App\Exceptions\ConversationAnswerInProgressException;
use App\Models\User;
use App\Services\ConversationDeletionService;
use App\Services\DocumentService;
use App\Support\DemoCorpus;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Remet à zéro le compte de démonstration : supprime ses documents et ses conversations par les
 * services de l'application (journal compris). Le compte, ses requêtes, ses achats et ses
 * factures restent. Protections contre une erreur de numéro : le compte doit avoir un document du
 * corpus (ou être vide), et les autres documents demandent une option explicite.
 */
#[Signature('demo:reset-account {user : Numéro du compte de démonstration} {--dry-run : Affiche ce qui serait supprimé, sans rien écrire} {--force : Sans demander de confirmation} {--with-other-documents : Supprime aussi les documents qui ne viennent pas du corpus}')]
#[Description('Supprime les documents et les conversations du compte de démonstration')]
class ResetDemoAccount extends Command
{
    use SelectsDemoAccount;

    public function handle(DocumentService $documents, ConversationDeletionService $conversations): int
    {
        $account = $this->demoAccount();

        if ($account === null || ! $this->looksLikeDemoAccount($account)) {
            return self::FAILURE;
        }

        $this->info(sprintf(
            'Compte %d (%s) : %d document(s) et %d conversation(s).',
            $account->id,
            $account->email,
            $account->documents()->count(),
            $account->conversations()->count(),
        ));

        if ($this->option('dry-run')) {
            return self::SUCCESS;
        }

        if (! $this->option('force') && ! $this->confirm('Supprimer définitivement ces documents et conversations ?')) {
            $this->warn('Rien n’a été supprimé.');

            return self::FAILURE;
        }

        // Les conversations d’abord : si une réponse est en cours, les documents restent.
        $deleted = 0;

        try {
            foreach ($account->conversations()->get() as $conversation) {
                $conversations->delete($account, $conversation);
                $deleted++;
            }
        } catch (ConversationAnswerInProgressException) {
            $this->error("Une réponse est en cours sur ce compte : {$deleted} conversation(s) supprimée(s), aucun document. Relancez la commande quand elle sera finie.");

            return self::FAILURE;
        }

        foreach ($account->documents()->get() as $document) {
            $documents->delete($document, $account);
        }

        $this->info('Compte remis à zéro.');

        return self::SUCCESS;
    }

    private function looksLikeDemoAccount(User $account): bool
    {
        $documents = $account->documents()->count();
        $others = $account->documents()->whereNotIn('original_name', DemoCorpus::fileNames())->count();

        if ($documents === $others && ($documents > 0 || $account->conversations()->exists())) {
            $this->error('Aucun document de ce compte ne vient du corpus de démonstration : vérifiez le numéro.');

            return false;
        }

        if ($others > 0 && ! $this->option('with-other-documents')) {
            $this->error("{$others} document(s) de ce compte ne viennent pas du corpus. Ajoutez --with-other-documents pour les supprimer aussi.");

            return false;
        }

        return true;
    }
}
