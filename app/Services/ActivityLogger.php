<?php

namespace App\Services;

use App\Enums\ActivityAction;
use App\Enums\ActivityChannel;
use App\Enums\ActivitySubject;
use App\Models\ActivityLog;
use App\Models\AiPricing;
use App\Models\Conversation;
use App\Models\Document;
use App\Models\Invoice;
use App\Models\User;
use Illuminate\Contracts\Auth\Authenticatable;
use Throwable;

/**
 * Point d'entrée unique du journal d'activité.
 *
 * Aucun texte libre n'est accepté : seulement une action de l'enum, l'utilisateur,
 * l'IP de la requête et la cible. Seul texte copié : le titre d'un document visé
 * (`subject_label`), pour que le journal le nomme même après sa suppression. Mots de
 * passe, jetons et contenu des documents ne peuvent pas se retrouver dans le journal.
 * Actions journalisées : docs/guide-administrateur.md (« Ce qui est journalisé ») ; conservation :
 * docs/security.md § 10.
 */
class ActivityLogger
{
    private const LABEL_MAX_LENGTH = 255;

    /**
     * Enregistre une action. Retourne null si l'écriture a échoué : une panne
     * du journal ne doit jamais bloquer la connexion ou l'action de l'utilisateur.
     *
     * @param  ?Authenticatable  $user  auteur de l'action
     * @param  User|Document|Invoice|Conversation|AiPricing|null  $subject  cible de l'action (compte, document, facture, conversation ou ligne de la grille tarifaire)
     */
    public function record(ActivityAction $action, ?Authenticatable $user = null, User|Document|Invoice|Conversation|AiPricing|null $subject = null): ?ActivityLog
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
                $subject instanceof Conversation => ActivitySubject::Conversation,
                $subject instanceof AiPricing => ActivitySubject::AiPricing,
                default => null,
            };
            $log->subject_id = $subject?->getKey();
            $log->subject_label = $subject instanceof Document ? mb_substr($subject->title, 0, self::LABEL_MAX_LENGTH) : null;
            $log->channel = $this->channel();
            $log->save();

            return $log;
        } catch (Throwable $exception) {
            report($exception);

            return null;
        }
    }

    /**
     * Origine de l'action : l'API REST (`/api/…`), le site, ou rien hors d'une requête
     * HTTP routée (commande, tâche planifiée, job du worker).
     */
    private function channel(): ?ActivityChannel
    {
        if (request()->route() === null) {
            return null;
        }

        return request()->is('api/*') ? ActivityChannel::Api : ActivityChannel::Web;
    }
}
