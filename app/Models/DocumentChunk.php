<?php

namespace App\Models;

use Database\Factories\DocumentChunkFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Casts\AsVector;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * Morceau d'un document avec son vecteur. `user_id` est recopié du document pour que les
 * recherches filtrent par compte dans la requête elle-même (docs/ai.md § 11).
 */
#[Fillable(['position', 'content', 'start_offset', 'end_offset', 'section', 'table_header', 'embedding_model', 'embedding'])]
#[Hidden(['embedding'])]
class DocumentChunk extends Model
{
    /** @use HasFactory<DocumentChunkFactory> */
    use HasFactory;

    /**
     * Recopie le propriétaire du document à la création du morceau.
     */
    protected static function booted(): void
    {
        static::creating(function (DocumentChunk $chunk): void {
            $chunk->user_id ??= Document::query()->whereKey($chunk->document_id)->value('user_id');
        });
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return [
            'embedding' => AsVector::class,
        ];
    }

    /**
     * @return BelongsTo<Document, $this>
     */
    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class);
    }

    /**
     * Propriétaire du document, recopié ici pour filtrer la recherche vectorielle.
     *
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Réponses de l'assistant qui ont utilisé ce morceau comme source.
     *
     * @return BelongsToMany<Message, $this>
     */
    public function answers(): BelongsToMany
    {
        return $this->belongsToMany(Message::class, 'message_sources')->withPivot('score');
    }
}
