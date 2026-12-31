<?php

namespace App\Models;

use App\Enums\SubscriptionStatus;
use Database\Factories\SubscriptionFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * L'abonnement d'un compte : quota de requêtes et période en cours. Aucun champ n'est assignable en masse : les dates et le statut ne sont
 * écrits que par `SubscriptionService`, le quota aussi par `CreditService` (consommation et
 * remboursement).
 *
 * @property SubscriptionStatus $status
 * @property int $requests_per_period
 * @property int $requests_left
 * @property Carbon $started_at
 * @property Carbon $current_period_ends_at
 * @property Carbon|null $cancelled_at
 */
class Subscription extends Model
{
    /** @use HasFactory<SubscriptionFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => SubscriptionStatus::class,
            'started_at' => 'datetime',
            'current_period_ends_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    /**
     * Abonnement dont on peut encore consommer le quota : actif (même si sa période vient
     * de finir : le renouvellement horaire ne l'a pas encore traité, le quota payé ne
     * disparaît pas et un second abonnement reste refusé), ou résilié mais dont la période
     * payée n'est pas terminée. Un abonnement actif dont le renouvellement est impossible
     * (compte désactivé) est expiré par `SubscriptionService::expireEnded()`.
     *
     * @param  Builder<Subscription>  $query
     * @return Builder<Subscription>
     */
    public function scopeUsable(Builder $query): Builder
    {
        return $query->where(function (Builder $query): void {
            $query->where('status', SubscriptionStatus::Active->value)
                ->orWhere(fn (Builder $cancelled) => $cancelled
                    ->where('status', SubscriptionStatus::Cancelled->value)
                    ->where('current_period_ends_at', '>', now()));
        });
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<Purchase, $this>
     */
    public function purchase(): BelongsTo
    {
        return $this->belongsTo(Purchase::class);
    }
}
