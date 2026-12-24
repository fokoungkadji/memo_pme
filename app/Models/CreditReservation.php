<?php

namespace App\Models;

use App\Enums\CreditSource;
use App\Enums\ReservationStatus;
use Database\Factories\CreditReservationFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Requête réservée pour une question. Aucun champ n'est assignable en masse :
 * seul `App\Services\CreditReservations` écrit ces lignes (`forceFill`, UPDATE conditionnel).
 *
 * @property string $id
 * @property int $user_id
 * @property CreditSource $source
 * @property ReservationStatus $status
 * @property Carbon|null $alive_until
 * @property Carbon|null $abandon_after
 * @property Carbon|null $settled_at
 * @property Carbon $created_at
 */
class CreditReservation extends Model
{
    /** @use HasFactory<CreditReservationFactory> */
    use HasFactory, HasUuids;

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'status' => 'reserved',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'source' => CreditSource::class,
            'status' => ReservationStatus::class,
            'alive_until' => 'datetime',
            'abandon_after' => 'datetime',
            'settled_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
