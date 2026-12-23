<?php

namespace App\Services;

use App\Enums\ActivityAction;
use App\Enums\ActivitySubject;
use App\Models\ActivityLog;
use App\Models\Document;
use App\Models\Invoice;
use App\Models\User;
use Illuminate\Contracts\Auth\Authenticatable;
use Throwable;

/**
 * Point d'entrée unique du journal d'activité.
 *
 * Aucun texte libre n'est accepté : seulement une action de l'enum, l'utilisateur
 * et l'IP de la requête. Mots de passe, jetons et contenu des documents ne
 * peuvent donc pas se retrouver dans le journal.
 */
class ActivityLogger
{
    /**
     * Enregistre une action. Retourne null si l'écriture a échoué : une panne
     * du journal ne doit jamais bloquer la connexion ou l'action de l'utilisateur.
     *
     * @param  ?Authenticatable  $user  auteur de l'action
     * @param  User|Document|Invoice|null  $subject  cible de l'action (compte, document ou facture visé par un administrateur)
     */
    public function record(ActivityAction $action, ?Authenticatable $user = null, User|Document|Invoice|null $subject = null): ?ActivityLog
    {
        try {
            $log = new ActivityLog([
                'action' => $action,
                // request()->ip() ne lit X-Forwarded-For que si les proxys sont
                // déclarés : si un reverse proxy est placé devant la VM, configurer
                // trustProxies (bootstrap/app.php), sinon on journalise l'IP du proxy.
                'ip_address' => request()->ip(),
            ]);
            $log->user_id = $user?->getAuthIdentifier();
            $log->subject_type = match (true) {
                $subject instanceof User => ActivitySubject::User,
                $subject instanceof Document => ActivitySubject::Document,
                $subject instanceof Invoice => ActivitySubject::Invoice,
                default => null,
            };
            $log->subject_id = $subject?->getKey();
            $log->save();

            return $log;
        } catch (Throwable $exception) {
            report($exception);

            return null;
        }
    }
}
