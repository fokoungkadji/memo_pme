<?php

namespace App\Models;

use App\Enums\DocumentType;
use App\Enums\ExtractionFailure;
use App\Enums\ExtractionStatus;
use App\Support\LikePattern;
use Database\Factories\DocumentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Le texte extrait et l'état de l'extraction ne sont écrits que par le serveur
 * (job ExtractDocumentText) : ils ne sont pas dans #[Fillable].
 *
 * @property DocumentType $type
 * @property int|null $size_bytes Taille du fichier stocké, écrite par DocumentService::store().
 * @property ExtractionStatus $extraction_status
 * @property ExtractionFailure|null $extraction_failure
 * @property int|null $word_count
 * @property Carbon|null $extracted_at
 */
#[Fillable(['title', 'description', 'original_name', 'file_path', 'type'])]
class Document extends Model
{
    /** @use HasFactory<DocumentFactory> */
    use HasFactory;

    /**
     * Valeur par défaut de la colonne, connue aussi d'un modèle tout juste créé.
     *
     * @var array<string, string>
     */
    protected $attributes = [
        'extraction_status' => 'pending',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => DocumentType::class,
            'size_bytes' => 'integer',
            'extraction_status' => ExtractionStatus::class,
            'extraction_failure' => ExtractionFailure::class,
            'word_count' => 'integer',
            'extracted_at' => 'datetime',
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
     * @return HasMany<DocumentChunk, $this>
     */
    public function chunks(): HasMany
    {
        return $this->hasMany(DocumentChunk::class);
    }

    /**
     * Titre contenant le texte cherché ; `%` et `_` sont cherchés tels quels, pas
     * comme jokers SQL (requête préparée, valeur liée).
     *
     * @param  Builder<Document>  $query
     * @return Builder<Document>
     */
    public function scopeWhereTitleContains(Builder $query, string $search): Builder
    {
        return $query->where('title', 'like', LikePattern::contains($search));
    }
}
