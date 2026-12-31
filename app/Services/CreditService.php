<?php

namespace App\Services;

use App\Enums\CreditSource;
use App\Exceptions\InsufficientCreditsException;
use App\Models\Subscription;
use App\Models\User;
use App\Support\CreditBalance;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Point d'entrée unique des requêtes disponibles d'un compte.
 *
 * Ordre de consommation : requêtes gratuites, puis quota de l'abonnement, puis
 * crédits achetés. Toute écriture se fait dans une transaction, sous verrou sur la
 * ligne de l'utilisateur : deux requêtes simultanées ne peuvent pas consommer le même crédit.
 * Les soldes sont relus sous verrou, jamais d'après le modèle passé en argument
 * (il peut être périmé).
 */
class CreditService
{
    /**
     * Lecture sans verrou, à l'état actuel de la base : un indicateur (bouton, message),
     * pas une garantie. La garantie, c'est `consumeRequest()`.
     */
    public function canMakeRequest(User $user): bool
    {
        return $this->balance($user)->total() > 0;
    }

    public function balance(User $user): CreditBalance
    {
        $row = User::query()->toBase()
            ->select(['free_requests_left', 'credits_balance'])
            ->where('id', $user->getKey())
            ->first();

        $subscription = Subscription::query()->usable()->where('user_id', $user->getKey())->first();

        return new CreditBalance(
            freeRequests: (int) ($row->free_requests_left ?? 0),
            subscriptionRequests: $subscription === null ? 0 : $subscription->requests_left,
            credits: (int) ($row->credits_balance ?? 0),
            subscriptionEndsAt: $subscription?->current_period_ends_at,
        );
    }

    /**
     * Consomme une requête et dit laquelle des trois sources l'a fournie.
     *
     * @throws InsufficientCreditsException si le compte n'a plus rien
     */
    public function consumeRequest(User $user): CreditSource
    {
        $source = DB::transaction(function () use ($user): CreditSource {
            $locked = $this->lockUser($user);

            if ($locked->free_requests_left > 0) {
                $locked->decrement('free_requests_left');

                return CreditSource::Free;
            }

            $subscription = $this->lockUsableSubscription($user);

            if ($subscription !== null && $subscription->requests_left > 0) {
                $subscription->decrement('requests_left');

                return CreditSource::Subscription;
            }

            if ($locked->credits_balance > 0) {
                $locked->decrement('credits_balance');

                return CreditSource::Credits;
            }

            throw new InsufficientCreditsException;
        });

        $user->refresh();

        return $source;
    }

    /**
     * Ajoute des crédits achetés.
     *
     * @throws InvalidArgumentException si la quantité n'est pas strictement positive
     */
    public function addCredits(User $user, int $credits): void
    {
        if ($credits < 1) {
            throw new InvalidArgumentException('Le nombre de crédits ajoutés doit être positif.');
        }

        DB::transaction(function () use ($user, $credits): void {
            $this->lockUser($user)->increment('credits_balance', $credits);
        });

        $user->refresh();
    }

    /**
     * Rend une requête consommée (appelée par CreditReservations quand la réservation est rendue).
     * Un quota d'abonnement qui n'existe plus est rendu en crédit acheté.
     */
    public function refundRequest(User $user, CreditSource $source): void
    {
        DB::transaction(function () use ($user, $source): void {
            $locked = $this->lockUser($user);

            if ($source === CreditSource::Free) {
                $locked->increment('free_requests_left');

                return;
            }

            $subscription = $source === CreditSource::Subscription ? $this->lockUsableSubscription($user) : null;

            if ($subscription !== null) {
                // Plafonné au quota : si la période a été renouvelée entre-temps, le quota est
                // déjà plein et la requête rendue ne doit pas le dépasser.
                if ($subscription->requests_left < $subscription->requests_per_period) {
                    $subscription->increment('requests_left');
                }

                return;
            }

            $locked->increment('credits_balance');
        });

        $user->refresh();
    }

    private function lockUser(User $user): User
    {
        return User::query()->whereKey($user->getKey())->lockForUpdate()->firstOrFail();
    }

    private function lockUsableSubscription(User $user): ?Subscription
    {
        return Subscription::query()->usable()->where('user_id', $user->getKey())->lockForUpdate()->first();
    }
}
