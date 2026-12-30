<?php

namespace App\Services;

use App\Enums\ActivityAction;
use App\Enums\ActivitySubject;
use App\Exceptions\LastAdminException;
use App\Models\ActivityLog;
use App\Models\User;
use App\Support\AccountSessions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;

/**
 * Suppression d'un compte, par son titulaire (profil) ou par un administrateur.
 *
 * Les documents, morceaux, conversations et messages disparaissent par cascade en
 * base ; les fichiers stockés, les sessions et les jetons de l'API sont supprimés ici.
 * Le journal est gardé : ses lignes passent à `user_id` null (clé étrangère), et le titre
 * de ses documents y est remplacé par un texte neutre (docs/security.md, § 10).
 * Les droits sont contrôlés avant l'appel (mot de passe ou UserPolicy).
 */
class AccountDeletionService
{
    private const TRANSACTION_ATTEMPTS = 3;

    public function __construct(
        private ActivityLogger $activityLogger,
        private DocumentService $documents,
        private AccountSessions $sessions,
    ) {}

    /**
     * La ligne de journal est écrite avant la suppression, pour garder l'IP, et hors de
     * la transaction : `ActivityLogger` avale ses erreurs et masquerait un interblocage
     * que la transaction doit pouvoir rejouer. Elle est retirée si la suppression est refusée.
     *
     * @param  User|null  $admin  administrateur auteur de la suppression ; null quand le titulaire supprime son compte
     *
     * @throws LastAdminException
     */
    public function delete(User $account, ?User $admin = null): void
    {
        $deletionLog = $admin === null
            ? $this->activityLogger->record(ActivityAction::AccountDeleted, $account)
            : $this->activityLogger->record(ActivityAction::AdminUserDeleted, $admin, $account);

        try {
            $filePaths = $this->deleteUser($account);
        } catch (LastAdminException $exception) {
            $deletionLog?->delete();

            throw $exception;
        }

        $this->documents->deleteFiles($filePaths);
        $this->sessions->endAll($account);
    }

    /**
     * Supprime l'utilisateur dans une transaction ; le modèle refuse de supprimer le
     * dernier administrateur actif (`LastAdminException`). Jusqu'à 3 essais : deux
     * suppressions simultanées peuvent provoquer un interblocage, qu'un nouvel essai résout.
     *
     * @return list<string> chemins des fichiers des documents supprimés
     *
     * @throws LastAdminException
     */
    private function deleteUser(User $account): array
    {
        return DB::transaction(function () use ($account): array {
            // Le compte d'abord, puis ses achats : même ordre que le paiement et le renouvellement.
            User::query()->whereKey($account->getKey())->lockForUpdate()->first();

            /** @var list<string> $filePaths */
            $filePaths = $account->documents()->pluck('file_path')->all();
            $this->anonymizeDocumentTitles($account);
            // La copie de l'acheteur sur les achats ne sert qu'à émettre la facture : les
            // factures émises ont la leur, conservée par obligation (docs/security.md, § 10).
            $account->purchases()->update(['billing_snapshot' => null]);
            // Indexée par email, sans clé étrangère : rien d'autre ne la supprimerait.
            Password::deleteToken($account);
            $account->delete();

            return $filePaths;
        }, self::TRANSACTION_ATTEMPTS);
    }

    /**
     * Le titre d'un document peut être personnel (« Bilan médical… ») : il disparaît de toutes
     * les lignes qui visent un document du compte, les siennes comme celles des administrateurs
     * qui l'ont consulté. Documents du compte : ceux qu'il a encore et ceux que ses propres lignes
     * de dépôt nomment (supprimés par lui avant son compte). Les documents d'autres comptes qu'il
     * a consultés comme administrateur gardent leur titre.
     */
    private function anonymizeDocumentTitles(User $account): void
    {
        $uploadedDocumentIds = ActivityLog::query()
            ->where('user_id', $account->id)
            ->where('action', ActivityAction::DocumentUpload)
            ->where('subject_type', ActivitySubject::Document)
            ->whereNotNull('subject_id')
            ->select('subject_id');

        ActivityLog::query()
            ->whereNotNull('subject_label')
            ->where('subject_type', ActivitySubject::Document)
            ->where(fn ($query) => $query
                ->whereIn('subject_id', $account->documents()->select('id'))
                ->orWhereIn('subject_id', $uploadedDocumentIds))
            ->update(['subject_label' => ActivityLog::ANONYMIZED_DOCUMENT_LABEL]);
    }
}
