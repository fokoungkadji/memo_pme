<?php

namespace App\Services;

use App\Enums\ActivityAction;
use App\Enums\ActivitySubject;
use App\Exceptions\LastAdminException;
use App\Models\ActivityLog;
use App\Models\User;
use App\Support\AccountSessions;
use Illuminate\Support\Facades\DB;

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
            /** @var list<string> $filePaths */
            $filePaths = $account->documents()->pluck('file_path')->all();
            $this->anonymizeDocumentTitles($account);
            $account->delete();

            return $filePaths;
        }, self::TRANSACTION_ATTEMPTS);
    }

    /**
     * Le titre d'un document peut être personnel (« Bilan médical… ») : il disparaît des lignes
     * du compte et de celles qui visent ses documents (consultation par un administrateur).
     */
    private function anonymizeDocumentTitles(User $account): void
    {
        ActivityLog::query()
            ->whereNotNull('subject_label')
            ->where(function ($query) use ($account): void {
                $query->where('user_id', $account->id)
                    ->orWhere(fn ($query) => $query
                        ->where('subject_type', ActivitySubject::Document)
                        ->whereIn('subject_id', $account->documents()->select('id')));
            })
            ->update(['subject_label' => ActivityLog::ANONYMIZED_DOCUMENT_LABEL]);
    }
}
