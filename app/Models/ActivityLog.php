<?php

namespace App\Models;

use App\Enums\ActivityAction;
use App\Enums\ActivityChannel;
use App\Enums\ActivitySubject;
use Database\Factories\ActivityLogFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * La cible (`subject_type`, `subject_id`) et l'origine (`channel`) sont écrites par ActivityLogger seulement.
 *
 * Vie privée (docs/security.md, § 10) : une ligne est supprimée après RETENTION_MONTHS mois
 * (`model:prune`, planifié chaque jour dans routes/console.php) ; à la suppression d'un compte,
 * le titre de ses documents est remplacé par ANONYMIZED_DOCUMENT_LABEL (AccountDeletionService).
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

    use MassPrunable;

    /** Durée de conservation d'une ligne du journal. */
    public const int RETENTION_MONTHS = 12;

    /** Remplace le titre d'un document dans les lignes d'un compte supprimé. */
    public const string ANONYMIZED_DOCUMENT_LABEL = 'Document supprimé';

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
     * Lignes à supprimer par `model:prune` : plus vieilles que RETENTION_MONTHS mois.
     *
     * @return Builder<static>
     */
    public function prunable(): Builder
    {
        return static::query()->where('created_at', '<', now()->subMonths(self::RETENTION_MONTHS));
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
