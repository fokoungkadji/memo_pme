<?php

namespace App\Models;

use App\Enums\ActivityAction;
use App\Enums\ActivityChannel;
use App\Enums\ActivitySubject;
use Database\Factories\ActivityLogFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * La cible (`subject_type`, `subject_id`) et l'origine (`channel`) sont écrites par ActivityLogger seulement.
 *
 * @property ActivityAction $action
 * @property ActivitySubject|null $subject_type
 * @property int|null $subject_id
 * @property string|null $subject_label
 * @property ActivityChannel|null $channel
 * @property Carbon|null $created_at
 */
#[Fillable(['action', 'ip_address'])]
class ActivityLog extends Model
{
    /** @use HasFactory<ActivityLogFactory> */
    use HasFactory;

    /**
     * Le journal n'a qu'une date de création.
     */
    public const UPDATED_AT = null;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'action' => ActivityAction::class,
            'subject_type' => ActivitySubject::class,
            'subject_id' => 'integer',
            'channel' => ActivityChannel::class,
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
