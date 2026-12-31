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
 * factures restent. Refuse un compte dont aucun document ne vient du corpus : protection contre
 * une erreur de numéro.
 */
#[Signature('demo:reset-account {user : Numéro du compte de démonstration} {--dry-run : Affiche ce qui serait supprimé, sans rien écrire} {--force : Sans demander de confirmation}')]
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

        // Les conversations d'abord : une réponse en cours arrête tout avant la première suppression.
        try {
            foreach ($account->conversations()->get() as $conversation) {
                $conversations->delete($account, $conversation);
            }
        } catch (ConversationAnswerInProgressException) {
            $this->error('Une réponse est en cours sur ce compte : relancez la commande quand elle sera finie.');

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
        if (! $account->documents()->exists() || $account->documents()->whereIn('original_name', DemoCorpus::fileNames())->exists()) {
            return true;
        }

        $this->error('Aucun document de ce compte ne vient du corpus de démonstration : vérifiez le numéro.');

        return false;
    }
}
