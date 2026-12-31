<?php

namespace App\Models;

use App\Enums\AnswerOutcome;
use App\Enums\MessageRole;
use App\Enums\MessageStatus;
use Database\Factories\MessageFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Un message d'une conversation (docs/ai.md § 17). `status`, `error_message` et `credit_reservation_id`
 * ne sont pas assignables en masse : seul `AnswerRecorder` les écrit (`forceFill`).
 *
 * @property int $id
 * @property int $conversation_id
 * @property MessageRole $role
 * @property string $content
 * @property MessageStatus|null $status
 * @property string|null $error_message
 * @property string|null $credit_reservation_id
 * @property Carbon $created_at
 */
#[Fillable(['role', 'content'])]
class Message extends Model
{
    /** @use HasFactory<MessageFactory> */
    use HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'role' => MessageRole::class,
            'status' => MessageStatus::class,
        ];
    }

    /**
     * Vrai si la requête de cette réponse a été rendue (règle unique : AnswerOutcome::keepsRequest()).
     */
    public function requestWasRefunded(): bool
    {
        $outcome = match ($this->status) {
            MessageStatus::Failed => AnswerOutcome::Failed,
            MessageStatus::Interrupted => AnswerOutcome::Interrupted,
            MessageStatus::Stopped => AnswerOutcome::fromStop($this->content),
            MessageStatus::NotFound => AnswerOutcome::NotFound,
            default => null,
        };

        return $outcome !== null && ! $outcome->keepsRequest();
    }

    /**
     * Ce qui est ajouté sous une réponse dont la requête a été rendue (chaîne vide sinon).
     */
    public function refundNotice(): string
    {
        if (! $this->requestWasRefunded()) {
            return '';
        }

        // Le conseil ne vaut que pour la phrase « je ne trouve pas », pas pour un document en préparation.
        $hint = $this->status === MessageStatus::NotFound && $this->content === __('assistant.not_found.nothing_found');

        return __('assistant.chat.not_counted').($hint ? ' '.__('assistant.chat.not_found_hint') : '');
    }

    /**
     * @return BelongsTo<Conversation, $this>
     */
    public function conversation(): BelongsTo
    {
        return $this->belongsTo(Conversation::class);
    }

    /**
     * Extraits envoyés au modèle pour cette réponse (cités ou non). Les lignes survivent à la
     * suppression ou à la réindexation du document (voir MessageSource).
     *
     * @return HasMany<MessageSource, $this>
     */
    public function sources(): HasMany
    {
        return $this->hasMany(MessageSource::class)->orderBy('citation_number');
    }
}
