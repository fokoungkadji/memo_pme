<?php

namespace App\Services;

use App\Enums\ReservationPhase;
use App\Enums\ReservationStatus;
use App\Exceptions\InsufficientCreditsException;
use App\Exceptions\QuestionAlreadyInProgressException;
use App\Models\CreditReservation;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Réservation de la requête consommée par une question (docs/ai.md § 14).
 *
 * Règle : une requête est réservée au début (avant tout appel à l'IA), puis confirmée
 * quand une réponse utile a été produite, ou rendue si la réponse échoue. Le choix
 * entre les deux est fait par App\Enums\AnswerOutcome.
 *
 * - Un seul passage de « reserved » à un état final : UPDATE conditionnel, donc un
 *   remboursement ne peut pas avoir lieu deux fois, même depuis une copie périmée.
 * - Une seule question en cours par compte, vérifiée sous le verrou de la ligne `users`
 *   (celui de CreditService) : un double clic ne consomme jamais deux requêtes.
 * - La question donne des signes de vie (`keepAlive()`, délais de ReservationPhase). Un
 *   processus tué ne bloque plus le compte après `alive_until` ; sa réservation restée
 *   « reserved » est rendue après `abandon_after` par `releaseStale()` (commande
 *   ai:release-stale-reservations, planifiée).
 */
class CreditReservations
{
    /**
     * Ancienne règle (création + 690 s), pour une réservation sans signe de vie écrit : écrite
     * par l'ancien code entre la migration et la bascule d'un déploiement.
     */
    public const int LEGACY_ABANDON_SECONDS = 690;

    /**
     * Réservations lues par lot lors du rendu des réservations abandonnées.
     */
    public const int RELEASE_BATCH_SIZE = 100;

    public function __construct(private readonly CreditService $credits) {}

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
                ->where('alive_until', '>', now())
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
                ...$this->livenessColumns(ReservationPhase::Searching),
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
     * Signe de vie de la question : repousse les deux délais selon sa phase. Sans effet sur
     * une réservation déjà réglée.
     */
    public function keepAlive(CreditReservation $reservation, ReservationPhase $phase): void
    {
        CreditReservation::query()
            ->whereKey($reservation->getKey())
            ->where('status', ReservationStatus::Reserved->value)
            ->update([...$this->livenessColumns($phase), 'updated_at' => now()]);
    }

    /**
     * Rend les réservations abandonnées (plus aucun signe de vie depuis le pire cas de leur
     * phase). Retourne leur nombre.
     */
    public function releaseStale(): int
    {
        $released = 0;

        CreditReservation::query()
            ->where('status', ReservationStatus::Reserved->value)
            ->where(fn (Builder $query) => $this->whereAbandoned($query))
            // Par identifiant et non par page : chaque remboursement retire la ligne du résultat, une
            // pagination par décalage sauterait des réservations encore à rendre.
            ->lazyById(self::RELEASE_BATCH_SIZE)
            ->each(function (CreditReservation $reservation) use (&$released): void {
                if ($this->settle($reservation, ReservationStatus::Refunded, onlyIfAbandoned: true)) {
                    $released++;
                    Log::warning('Réservation de requête abandonnée, requête rendue.', [
                        'reservation' => $reservation->id,
                        'source' => $reservation->source->value,
                    ]);
                }
            });

        return $released;
    }

    /**
     * @return array{alive_until: Carbon, abandon_after: Carbon}
     */
    private function livenessColumns(ReservationPhase $phase): array
    {
        return [
            'alive_until' => now()->addSeconds($phase->blockSeconds()),
            'abandon_after' => now()->addSeconds($phase->abandonSeconds()),
        ];
    }

    /**
     * Plus aucun signe de vie depuis le pire cas de sa phase (ou, sans signe de vie écrit,
     * ancienne règle).
     */
    private function whereAbandoned(Builder $query): void
    {
        $query->where('abandon_after', '<=', now())
            ->orWhere(fn (Builder $legacy) => $legacy->whereNull('abandon_after')->where('created_at', '<=', now()->subSeconds(self::LEGACY_ABANDON_SECONDS)));
    }

    /**
     * @param  bool  $onlyIfAbandoned  Revérifie l'abandon DANS l'UPDATE : un signe de vie arrivé
     *                                 après la lecture du lot empêche le remboursement.
     */
    private function settle(CreditReservation $reservation, ReservationStatus $status, bool $onlyIfAbandoned = false): bool
    {
        $settled = DB::transaction(function () use ($reservation, $status, $onlyIfAbandoned): bool {
            $updated = CreditReservation::query()
                ->whereKey($reservation->getKey())
                ->where('status', ReservationStatus::Reserved->value)
                ->when($onlyIfAbandoned, fn (Builder $query) => $query->where(fn (Builder $abandoned) => $this->whereAbandoned($abandoned)))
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
