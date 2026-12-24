<?php

namespace App\Services;

use App\Enums\ReservationStatus;
use App\Exceptions\InsufficientCreditsException;
use App\Exceptions\QuestionAlreadyInProgressException;
use App\Models\CreditReservation;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Réservation de la requête consommée par une question (tâche 20.1).
 *
 * Règle : une requête est réservée au début (avant tout appel à l'IA), puis confirmée
 * quand une réponse utile a été produite, ou rendue si la réponse échoue. Le choix
 * entre les deux est fait par App\Services\Rag\Answering\AnswerOutcome.
 *
 * - Un seul passage de « reserved » à un état final : UPDATE conditionnel, donc un
 *   remboursement ne peut pas avoir lieu deux fois, même depuis une copie périmée.
 * - Une seule question en cours par compte, vérifiée sous le verrou de la ligne `users`
 *   (celui de CreditService) : un double clic ne consomme jamais deux requêtes.
 * - Une réservation restée « reserved » (processus tué) est rendue par
 *   `releaseStale()` (commande ai:release-stale-reservations, planifiée) et ne bloque
 *   plus le compte au-delà de `staleAfterSeconds()`.
 */
class CreditReservations
{
    /**
     * Marge ajoutée aux délais de la file, de l'embedding et de la génération.
     */
    public const int STALE_MARGIN_SECONDS = 120;

    /**
     * Réservations lues par lot lors du rendu des réservations abandonnées.
     */
    public const int RELEASE_BATCH_SIZE = 100;

    public function __construct(private readonly CreditService $credits) {}

    /**
     * Durée après laquelle une réservation non réglée est considérée comme abandonnée :
     * attente maximale dans la file + tous les essais de l'embedding et de la génération.
     */
    public static function staleAfterSeconds(): int
    {
        return (int) config('ai.queue.max_wait_seconds')
            + (int) config('ai.embeddings.timeout') * max(1, (int) config('ai.embeddings.retry.max_attempts'))
            + (int) config('ai.llm.timeout') * max(1, (int) config('ai.llm.retry.max_attempts'))
            + self::STALE_MARGIN_SECONDS;
    }

    /**
     * Réserve une requête pour une question.
     *
     * @throws QuestionAlreadyInProgressException si le compte a déjà une question en cours
     * @throws InsufficientCreditsException si le compte n'a plus rien
     */
    public function reserve(User $user): CreditReservation
    {
        return DB::transaction(function () use ($user): CreditReservation {
            User::query()->whereKey($user->getKey())->lockForUpdate()->firstOrFail();

            $inProgress = CreditReservation::query()
                ->where('user_id', $user->getKey())
                ->where('status', ReservationStatus::Reserved->value)
                ->where('created_at', '>', now()->subSeconds(self::staleAfterSeconds()))
                ->exists();

            if ($inProgress) {
                throw new QuestionAlreadyInProgressException;
            }

            $source = $this->credits->consumeRequest($user);

            $reservation = new CreditReservation;
            $reservation->forceFill([
                'user_id' => $user->getKey(),
                'source' => $source,
                'status' => ReservationStatus::Reserved,
            ])->save();

            return $reservation;
        });
    }

    /**
     * La requête reste consommée. Faux si la réservation était déjà réglée.
     */
    public function confirm(CreditReservation $reservation): bool
    {
        return $this->settle($reservation, ReservationStatus::Confirmed);
    }

    /**
     * La requête est rendue à sa source. Faux si la réservation était déjà réglée
     * (rien n'est alors rendu).
     */
    public function refund(CreditReservation $reservation): bool
    {
        return $this->settle($reservation, ReservationStatus::Refunded);
    }

    /**
     * Rend les réservations abandonnées. Retourne leur nombre.
     */
    public function releaseStale(): int
    {
        $released = 0;

        CreditReservation::query()
            ->where('status', ReservationStatus::Reserved->value)
            ->where('created_at', '<=', now()->subSeconds(self::staleAfterSeconds()))
            // Par identifiant et non par page : chaque remboursement retire la ligne du résultat, une
            // pagination par décalage sauterait des réservations encore à rendre.
            ->lazyById(self::RELEASE_BATCH_SIZE)
            ->each(function (CreditReservation $reservation) use (&$released): void {
                if ($this->refund($reservation)) {
                    $released++;
                    Log::warning('Réservation de requête abandonnée, requête rendue.', [
                        'reservation' => $reservation->id,
                        'source' => $reservation->source->value,
                    ]);
                }
            });

        return $released;
    }

    private function settle(CreditReservation $reservation, ReservationStatus $status): bool
    {
        $settled = DB::transaction(function () use ($reservation, $status): bool {
            $updated = CreditReservation::query()
                ->whereKey($reservation->getKey())
                ->where('status', ReservationStatus::Reserved->value)
                ->update(['status' => $status->value, 'settled_at' => now(), 'updated_at' => now()]);

            if ($updated !== 1) {
                return false;
            }

            if ($status === ReservationStatus::Refunded) {
                $this->credits->refundRequest(User::query()->findOrFail($reservation->user_id), $reservation->source);
            }

            return true;
        });

        $reservation->refresh();

        return $settled;
    }
}
