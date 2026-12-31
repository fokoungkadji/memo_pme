<?php

namespace App\Models;

use App\Enums\AiCostStatus;
use App\Enums\AnswerOutcome;
use Database\Factories\AiRequestFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Une requête IA, une par réponse (docs/ai.md § 17). Aucun champ n'est assignable en masse (tokens,
 * coût, statut : le serveur seul les écrit, `forceFill`). Tokens et coût peuvent être vides : les
 * tokens manquent si la génération n'a pas fini ; le coût manque quand il n'est pas calculable
 * ou pas encore calculé, et `cost_status` en donne la raison (docs/ai.md § 26).
 *
 * @property int $id
 * @property int|null $user_id
 * @property int|null $message_id
 * @property string $model
 * @property int|null $input_tokens
 * @property int|null $output_tokens
 * @property int|null $estimated_cost_micros
 * @property AiCostStatus|null $cost_status
 * @property int|null $ai_pricing_id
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
            'estimated_cost_micros' => 'integer',
            'cost_status' => AiCostStatus::class,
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
     * La ligne de la grille tarifaire qui a servi au calcul du coût.
     *
     * @return BelongsTo<AiPricing, $this>
     */
    public function pricing(): BelongsTo
    {
        return $this->belongsTo(AiPricing::class, 'ai_pricing_id');
    }

    /**
     * @return BelongsTo<Message, $this>
     */
    public function message(): BelongsTo
    {
        return $this->belongsTo(Message::class);
    }
}
