<?php

namespace App\Models;

use App\Enums\SourceAvailability;
use Database\Factories\MessageSourceFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Un extrait envoyé au modèle pour une réponse (docs/ai.md § 17). Aucun champ n'est assignable en
 * masse : seul `AnswerRecorder` écrit ces lignes. Le texte de l'extrait n'est JAMAIS copié ici :
 * on garde le titre du document (au moment de la réponse), le numéro de citation, les positions
 * et le score. `document_chunk_id` et `document_id` passent à NULL quand le morceau ou le document
 * disparaît ; la ligne survit (voir `availability()`).
 *
 * @property int $id
 * @property int $message_id
 * @property int|null $document_chunk_id
 * @property int|null $document_id
 * @property string $document_title
 * @property int $citation_number
 * @property bool $cited
 * @property int $start_offset
 * @property int $end_offset
 * @property float|null $score
 */
class MessageSource extends Model
{
    /** @use HasFactory<MessageSourceFactory> */
    use HasFactory;

    public $timestamps = false;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'cited' => 'boolean',
            'score' => 'float',
        ];
    }

    /**
     * Seulement les extraits que la réponse cite vraiment.
     *
     * @param  Builder<MessageSource>  $query
     * @return Builder<MessageSource>
     */
    public function scopeCited(Builder $query): Builder
    {
        return $query->where('cited', true);
    }

    public function availability(): SourceAvailability
    {
        return match (true) {
            $this->document_chunk_id !== null => SourceAvailability::Available,
            $this->document_id === null => SourceAvailability::DocumentDeleted,
            default => SourceAvailability::PassageChanged,
        };
    }

    /**
     * @return BelongsTo<Message, $this>
     */
    public function message(): BelongsTo
    {
        return $this->belongsTo(Message::class);
    }

    /**
     * @return BelongsTo<DocumentChunk, $this>
     */
    public function chunk(): BelongsTo
    {
        return $this->belongsTo(DocumentChunk::class, 'document_chunk_id');
    }

    /**
     * @return BelongsTo<Document, $this>
     */
    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class);
    }
}
