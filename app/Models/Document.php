<?php

namespace App\Models;

use App\Enums\DocumentType;
use App\Enums\ExtractionFailure;
use App\Enums\ExtractionStatus;
use App\Enums\IndexingFailure;
use App\Enums\IndexingStatus;
use App\Support\DocumentDate;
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
 * Le texte extrait, l'état de l'extraction et celui de l'indexation ne sont écrits
 * que par le serveur (jobs ExtractDocumentText, StartDocumentIndexing,
 * EmbedDocumentChunks) : ils ne sont pas dans #[Fillable].
 *
 * @property DocumentType $type
 * @property int|null $size_bytes Taille du fichier stocké, écrite par DocumentService::store().
 * @property ExtractionStatus $extraction_status
 * @property ExtractionFailure|null $extraction_failure
 * @property int|null $word_count
 * @property Carbon|null $extracted_at
 * @property Carbon|null $detected_date Date trouvée au début du texte (ExtractDocumentText).
 * @property Carbon|null $user_date Date saisie par l'utilisateur : l'emporte sur detected_date.
 * @property IndexingStatus $indexing_status
 * @property IndexingFailure|null $indexing_failure
 * @property int $indexing_processed Morceaux dont l'embedding est calculé (passage en cours).
 * @property int|null $indexing_total Morceaux à calculer (connu une fois le texte découpé).
 * @property string|null $indexing_run Identifiant du passage en cours (jobs d'indexation).
 * @property Carbon|null $indexed_at
 */
#[Fillable(['title', 'description', 'original_name', 'file_path', 'type'])]
class Document extends Model
{
    /** @use HasFactory<DocumentFactory> */
    use HasFactory;

    /**
     * Valeur par défaut de la colonne, connue aussi d'un modèle tout juste créé.
     *
     * @var array<string, int|string>
     */
    protected $attributes = [
        'extraction_status' => 'pending',
        'indexing_status' => 'pending',
        'indexing_processed' => 0,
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
            'detected_date' => 'date',
            'user_date' => 'date',
            'indexing_status' => IndexingStatus::class,
            'indexing_failure' => IndexingFailure::class,
            'indexing_processed' => 'integer',
            'indexing_total' => 'integer',
            'indexed_at' => 'datetime',
        ];
    }

    /**
     * Date transmise au modèle avec les extraits du document : saisie, sinon trouvée dans le
     * texte, sinon jour du dépôt (null seulement pour un modèle jamais enregistré).
     */
    public function documentDate(): ?DocumentDate
    {
        return DocumentDate::resolve($this->user_date, $this->detected_date, $this->created_at);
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
     * Titre contenant le texte cherché ; `%` et `_` sont cherchés tels quels, pas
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
