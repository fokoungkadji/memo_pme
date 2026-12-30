<?php

namespace App\Services;

use App\Contracts\PaymentGateway;
use App\Enums\ActivityAction;
use App\Enums\PaymentStatus;
use App\Enums\PurchaseType;
use App\Enums\SubscriptionStatus;
use App\Events\PurchaseCompleted;
use App\Exceptions\SubscriptionAlreadyActiveException;
use App\Models\Purchase;
use App\Models\Subscription;
use App\Models\User;
use App\Support\BuyerSnapshot;
use App\Support\SubscriptionPeriod;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Cycle de vie des abonnements : début (à la confirmation du paiement), résiliation,
 * renouvellement simulé (commande planifiée `billing:renew-subscriptions`).
 *
 * Un abonnement résilié reste utilisable jusqu'à la fin de la période payée, sans
 * remboursement. Ordre des verrous, partout : l'utilisateur, puis l'abonnement
 * (comme `CreditService`), pour éviter les interblocages.
 */
class SubscriptionService
{
    /** Ajouté à la désignation d'un renouvellement ; l'email de la facture le reconnaît. */
    public const string RENEWAL_SUFFIX = ' (renouvellement)';

    public function __construct(
        private PaymentGateway $gateway,
        private OfferCatalog $catalog,
        private ActivityLogger $activityLogger,
    ) {}

    /**
     * Crée l'abonnement d'un achat payé. À appeler dans la transaction qui confirme
     * l'achat, utilisateur déjà verrouillé.
     *
     * @throws SubscriptionAlreadyActiveException
     */
    public function start(Purchase $paidPurchase): Subscription
    {
        $userId = (int) $paidPurchase->user_id;

        if (Subscription::query()->usable()->where('user_id', $userId)->exists()) {
            throw new SubscriptionAlreadyActiveException;
        }

        $subscription = new Subscription;
        $subscription->forceFill([
            'user_id' => $userId,
            'purchase_id' => $paidPurchase->getKey(),
            'status' => SubscriptionStatus::Active,
            'requests_per_period' => $paidPurchase->credits,
            'requests_left' => $paidPurchase->credits,
            'started_at' => now(),
            'current_period_ends_at' => $this->endOfPeriodFrom(now()),
        ])->save();

        return $subscription;
    }

    /**
     * Résilie l'abonnement en cours : plus de renouvellement, mais le quota reste
     * utilisable jusqu'à la fin de la période. Retourne false s'il n'y a rien à résilier.
     */
    public function cancel(User $user): bool
    {
        $cancelled = DB::transaction(function () use ($user): bool {
            $subscription = Subscription::query()
                ->where('user_id', $user->getKey())
                ->where('status', SubscriptionStatus::Active->value)
                ->lockForUpdate()
                ->first();

            if ($subscription === null) {
                return false;
            }

            $subscription->forceFill([
                'status' => SubscriptionStatus::Cancelled,
                'cancelled_at' => now(),
            ])->save();

            return true;
        });

        if ($cancelled) {
            $this->activityLogger->record(ActivityAction::SubscriptionCancelled, $user);
        }

        return $cancelled;
    }

    /**
     * Renouvelle les abonnements actifs dont la période est terminée et expire les
     * autres (résiliés, ou dont le débit est refusé). Peut tourner plusieurs fois :
     * un abonnement déjà renouvelé n'est plus échu. L'échec d'un renouvellement n'arrête
     * pas les autres : il sera retenté au prochain passage.
     *
     * @return int nombre d'abonnements renouvelés
     */
    public function renewDue(): int
    {
        $renewed = 0;

        Subscription::query()
            ->where('status', SubscriptionStatus::Active->value)
            ->where('current_period_ends_at', '<=', now())
            ->whereHas('user', fn ($query) => $query->where('is_active', true))
            ->orderBy('id')
            ->pluck('id')
            ->each(function (int $id) use (&$renewed): void {
                try {
                    if ($this->renew($id)) {
                        $renewed++;
                    }
                } catch (Throwable $exception) {
                    // Sans le message : une erreur SQL cite les valeurs liées, dont l'adresse.
                    Log::error('Renouvellement d’abonnement en échec.', [
                        'subscription_id' => $id,
                        'exception' => $exception::class,
                        'code' => $exception->getCode(),
                        'file' => $exception->getFile(),
                        'line' => $exception->getLine(),
                    ]);
                }
            });

        $this->expireEnded();

        return $renewed;
    }

    /**
     * Passe à « expiré » les abonnements dont la période est terminée et qui ne seront
     * pas renouvelés : résiliés, ou actifs mais d'un compte désactivé (on ne débite pas
     * un compte désactivé, et un compte réactivé des mois plus tard n'est pas facturé à
     * son insu : il se réabonne s'il le souhaite).
     */
    public function expireEnded(): int
    {
        return Subscription::query()
            ->where('current_period_ends_at', '<=', now())
            ->where(fn ($query) => $query
                ->where('status', SubscriptionStatus::Cancelled->value)
                ->orWhere(fn ($active) => $active
                    ->where('status', SubscriptionStatus::Active->value)
                    ->whereHas('user', fn ($user) => $user->where('is_active', false))))
            ->update(['status' => SubscriptionStatus::Expired->value]);
    }

    private function renew(int $subscriptionId): bool
    {
        $userId = Subscription::query()->whereKey($subscriptionId)->value('user_id');

        if ($userId === null) {
            return false;
        }

        $outcome = DB::transaction(function () use ($subscriptionId, $userId): ?Purchase {
            $user = User::query()->whereKey($userId)->lockForUpdate()->first();
            $subscription = Subscription::query()->whereKey($subscriptionId)->lockForUpdate()->first();

            // Relecture sous verrou : une autre exécution a pu renouveler ou résilier entre-temps.
            if ($user === null || ! $user->is_active || $subscription === null
                || $subscription->status !== SubscriptionStatus::Active
                || $subscription->current_period_ends_at->isFuture()) {
                return null;
            }

            $offer = $this->catalog->subscription();
            // La date de facturation reste celle de l'abonnement (fin précédente + une période) ;
            // après une longue interruption du renouvellement, on repart d'aujourd'hui.
            $newEnd = $this->endOfPeriodFrom($subscription->current_period_ends_at);

            if ($newEnd->isPast()) {
                $newEnd = $this->endOfPeriodFrom(now());
            }

            $purchase = new Purchase([
                'type' => PurchaseType::Subscription,
                'label' => $offer->label.self::RENEWAL_SUFFIX,
                'currency' => (string) config('billing.currency'),
                'payment_reference' => $this->gateway->createPayment($user, $offer),
                'expires_at' => $newEnd,
            ]);
            $purchase->forceFill([
                'user_id' => $user->getKey(),
                'credits' => $subscription->requests_per_period,
                'amount_cents' => $offer->priceCents,
                'status' => PaymentStatus::Pending,
                // Adresse du jour du renouvellement ; sans adresse, l'abonnement continue
                // et la facture reste un PDF simple.
                'billing_snapshot' => BuyerSnapshot::fromUser($user)->toArray(),
            ]);

            if (! $this->gateway->charge($purchase)) {
                $purchase->forceFill(['status' => PaymentStatus::Failed])->save();
                $subscription->forceFill(['status' => SubscriptionStatus::Expired])->save();

                return $purchase;
            }

            $purchase->forceFill(['status' => PaymentStatus::Paid, 'paid_at' => now()])->save();
            $subscription->forceFill([
                'purchase_id' => $purchase->getKey(),
                'requests_left' => $subscription->requests_per_period,
                'current_period_ends_at' => $newEnd,
            ])->save();

            return $purchase;
        });

        if ($outcome === null) {
            return false;
        }

        if ($outcome->status === PaymentStatus::Paid) {
            event(new PurchaseCompleted($outcome));
            $this->activityLogger->record(ActivityAction::SubscriptionRenewed, $outcome->user);

            return true;
        }

        $this->activityLogger->record(ActivityAction::PurchaseFailed, $outcome->user);

        return false;
    }

    private function endOfPeriodFrom(Carbon $start): Carbon
    {
        return Carbon::instance(SubscriptionPeriod::endFrom($start));
    }
}
