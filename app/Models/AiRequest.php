<?php

namespace App\Models;

use App\Enums\AnswerOutcome;
use Database\Factories\AiRequestFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Une requête IA, une par réponse (tâche 20.4). Aucun champ n'est assignable en masse (tokens,
 * coût, statut : le serveur seul les écrit, `forceFill`). Tokens et coût peuvent être vides : le
 * coût sera calculé par la tâche 22, les tokens manquent si la génération n'a pas fini.
 *
 * @property int $id
 * @property int|null $user_id
 * @property int|null $message_id
 * @property string $model
 * @property int|null $input_tokens
 * @property int|null $output_tokens
 * @property string|null $estimated_cost
 * @property string $currency
 * @property AnswerOutcome|null $status
 * @property int|null $duration_ms
 * @property int|null $first_token_ms
 * @property int $invalid_citations
 */
class AiRequest extends Model
{
    /** @use HasFactory<AiRequestFactory> */
    use HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'estimated_cost' => 'decimal:6',
            'status' => AnswerOutcome::class,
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
     * @return BelongsTo<Message, $this>
     */
    public function message(): BelongsTo
    {
        return $this->belongsTo(Message::class);
    }
}
