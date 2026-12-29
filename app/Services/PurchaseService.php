<?php

namespace App\Services;

use App\Contracts\PaymentGateway;
use App\Enums\ActivityAction;
use App\Enums\PaymentStatus;
use App\Enums\PurchaseType;
use App\Events\PurchaseCompleted;
use App\Exceptions\InvalidOfferException;
use App\Exceptions\MissingBillingAddressException;
use App\Exceptions\SubscriptionAlreadyActiveException;
use App\Models\Purchase;
use App\Models\Subscription;
use App\Models\User;
use App\Support\BuyerSnapshot;
use Illuminate\Support\Facades\DB;

/**
 * Achats : création « en attente » d'après une offre du config, puis confirmation
 * ou échec du paiement. Le montant, les crédits et le statut ne viennent jamais du
 * navigateur : le serveur les écrit (`forceFill`).
 *
 * `complete()` et `fail()` sont idempotents : seule la ligne encore « en attente »
 * change d'état, sous verrou. Un double clic ou un rechargement ne crédite donc qu'une fois.
 */
class PurchaseService
{
    public function __construct(
        private OfferCatalog $catalog,
        private PaymentGateway $gateway,
        private CreditService $credits,
        private SubscriptionService $subscriptions,
        private ActivityLogger $activityLogger,
    ) {}

    /**
     * @throws InvalidOfferException
     * @throws SubscriptionAlreadyActiveException
     */
    public function start(User $user, string $offerId): Purchase
    {
        $offer = $this->catalog->find($offerId) ?? throw new InvalidOfferException;

        return DB::transaction(function () use ($user, $offer): Purchase {
            User::query()->whereKey($user->getKey())->lockForUpdate()->firstOrFail();

            if ($offer->type === PurchaseType::Subscription
                && Subscription::query()->usable()->where('user_id', $user->getKey())->exists()) {
                throw new SubscriptionAlreadyActiveException;
            }

            // Un clic répété (retour arrière, double clic) reprend l'achat en attente de la même
            // offre au même prix au lieu d'en créer un autre.
            $existing = Purchase::query()
                ->where('user_id', $user->getKey())
                ->where('status', PaymentStatus::Pending->value)
                ->where('type', $offer->type->value)
                ->where('label', $offer->label)
                ->where('credits', $offer->requests)
                ->where('amount_cents', $offer->priceCents)
                ->latest('id')
                ->first();

            if ($existing !== null) {
                return $existing;
            }

            $purchase = new Purchase([
                'type' => $offer->type,
                'label' => $offer->label,
                'currency' => (string) config('billing.currency'),
                'payment_reference' => $this->gateway->createPayment($user, $offer),
            ]);
            $purchase->forceFill([
                'user_id' => $user->getKey(),
                'credits' => $offer->requests,
                'amount_cents' => $offer->priceCents,
                'status' => PaymentStatus::Pending,
            ])->save();

            return $purchase;
        });
    }

    /**
     * Confirme le paiement : l'achat passe à « payé » et les crédits (ou l'abonnement)
     * sont accordés, une seule fois. Retourne false si l'achat n'était plus en attente.
     *
     * @throws SubscriptionAlreadyActiveException un abonnement est déjà en cours : l'achat reste en attente
     * @throws MissingBillingAddressException pas d'adresse de facturation : l'achat reste en attente
     */
    public function complete(Purchase $purchase): bool
    {
        // Lu hors transaction, pour verrouiller le compte avant l'achat (même ordre partout).
        $userId = Purchase::query()->whereKey($purchase->getKey())->value('user_id');

        if ($userId === null) {
            return false;
        }

        $completed = DB::transaction(function () use ($purchase, $userId): ?Purchase {
            $user = User::query()->whereKey($userId)->lockForUpdate()->first();
            $locked = Purchase::query()->whereKey($purchase->getKey())->lockForUpdate()->firstOrFail();

            // Relecture sous verrou : le compte a pu être supprimé entre-temps.
            if ($user === null || $locked->status !== PaymentStatus::Pending || $locked->user_id === null) {
                return null;
            }

            if (! $user->hasBillingAddress()) {
                throw new MissingBillingAddressException;
            }

            if ($locked->type === PurchaseType::Subscription) {
                $subscription = $this->subscriptions->start($locked);
                $locked->expires_at = $subscription->current_period_ends_at;
            } else {
                $this->credits->addCredits($user, $locked->credits);
            }

            $locked->forceFill([
                'status' => PaymentStatus::Paid,
                'paid_at' => now(),
                'billing_snapshot' => BuyerSnapshot::fromUser($user)->toArray(),
            ])->save();

            return $locked;
        });

        if ($completed === null) {
            return false;
        }

        $purchase->setRawAttributes($completed->getAttributes(), true);

        if ($completed->type === PurchaseType::Subscription) {
            $this->activityLogger->record(ActivityAction::SubscriptionStarted, $completed->user);
        }

        event(new PurchaseCompleted($completed));

        return true;
    }

    /**
     * Le paiement a échoué : aucun crédit. Retourne false si l'achat n'était plus en attente
     * (un achat payé ne peut pas devenir « échoué »).
     */
    public function fail(Purchase $purchase): bool
    {
        $failed = DB::transaction(function () use ($purchase): ?Purchase {
            $locked = Purchase::query()->whereKey($purchase->getKey())->lockForUpdate()->firstOrFail();

            if ($locked->status !== PaymentStatus::Pending) {
                return null;
            }

            $locked->forceFill(['status' => PaymentStatus::Failed])->save();

            return $locked;
        });

        if ($failed === null) {
            return false;
        }

        $purchase->setRawAttributes($failed->getAttributes(), true);
        $this->activityLogger->record(ActivityAction::PurchaseFailed, $failed->user);

        return true;
    }
}
