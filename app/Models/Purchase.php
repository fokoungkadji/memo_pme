<?php

namespace App\Models;

use App\Enums\PaymentStatus;
use App\Enums\PurchaseType;
use Database\Factories\PurchaseFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * @property PurchaseType $type
 * @property PaymentStatus $status
 * @property int $credits
 * @property int $amount_cents
 * @property Carbon|null $paid_at
 * @property Carbon|null $expires_at
 *
 * Le montant, les crédits, le statut et la date de paiement ne sont pas assignables
 * en masse : seul le code serveur les écrit (`forceFill`), d'après le pack choisi
 * et la confirmation de paiement, jamais d'après des données venues du navigateur.
 */
#[Fillable(['type', 'label', 'currency', 'payment_reference', 'expires_at'])]
class Purchase extends Model
{
    /** @use HasFactory<PurchaseFactory> */
    use HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => PurchaseType::class,
            'status' => PaymentStatus::class,
            'paid_at' => 'datetime',
            'expires_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return HasOne<Invoice, $this>
     */
    public function invoice(): HasOne
    {
        return $this->hasOne(Invoice::class);
    }
}
