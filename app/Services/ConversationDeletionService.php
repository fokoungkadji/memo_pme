<?php

namespace App\Services;

use App\Enums\ActivityAction;
use App\Enums\ReservationStatus;
use App\Exceptions\ConversationAnswerInProgressException;
use App\Models\Conversation;
use App\Models\CreditReservation;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Supprime une conversation de l'assistant (docs/ai.md § 24).
 *
 * Disparaissent avec elle (cascade en base) : ses messages, les sources de ces messages. Restent :
 * les lignes `ai_requests` (sans texte, `message_id` à NULL, pour le suivi des coûts), les réservations
 * de crédit (elles ne portent aucun lien vers la conversation) et la ligne de journal, qui ne contient
 * que l'identifiant : jamais le titre ni le contenu.
 *
 * Le droit (`ConversationPolicy::delete`) est vérifié par l'appelant, avant le chargement par la
 * relation du compte.
 */
class ConversationDeletionService
{
    /**
     * Après le règlement de la réservation, la réponse est encore en cours d'enregistrement (quelques
     * millisecondes) : la suppression attend ce court délai pour ne pas faire perdre une réponse déjà payée.
     */
    private const RECORDING_GRACE_SECONDS = 5;

    public function __construct(private readonly ActivityLogger $activity) {}

    /**
     * Une réponse est « en cours » seulement si la réservation du compte a un signe de vie récent : une
     * réservation morte (processus tué, onglet perdu) ne bloque rien. Le verrou sur la ligne du compte est
     * le même que celui de `CreditReservations::reserve()` : une question ne peut pas démarrer entre la
     * vérification et la suppression.
     *
     * @throws ConversationAnswerInProgressException
     */
    public function delete(User $user, Conversation $conversation): void
    {
        DB::transaction(function () use ($user, $conversation): void {
            User::query()->whereKey($user->getKey())->lockForUpdate()->firstOrFail();

            $inProgress = CreditReservation::query()
                ->where('user_id', $user->getKey())
                ->where(function ($query): void {
                    $query->where(function ($live): void {
                        $live->where('status', ReservationStatus::Reserved->value)->where('alive_until', '>', now());
                    })->orWhere('settled_at', '>', now()->subSeconds(self::RECORDING_GRACE_SECONDS));
                })
                ->exists();

            if ($inProgress) {
                throw new ConversationAnswerInProgressException;
            }

            $conversation->delete();
        });

        $this->activity->record(ActivityAction::ConversationDeleted, $user, $conversation);
    }
}
