<?php

namespace App\Services\Rag;

use App\Ai\VectorColumnDimension;
use App\Models\User;
use App\Support\DocumentDate;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Recherche des morceaux les plus proches d'une question, dans les documents d'UN utilisateur.
 *
 * Le propriétaire est un paramètre obligatoire (un User, jamais un identifiant venu du
 * navigateur) et le filtre `user_id` fait partie de la requête : impossible de chercher dans
 * les documents de tout le monde. Seuls comptent les documents déjà publiés au moins une fois
 * (`indexed_at`, qui reste rempli pendant une réindexation et après son échec : les anciens
 * morceaux restent valables) et les morceaux du modèle d'embeddings courant.
 *
 * Recherche exacte : l'index vectoriel (HNSW) est commun à tous les comptes. Utilisé avec le
 * filtre par utilisateur, MariaDB lit d'abord les voisins de tout le monde puis écarte ceux des
 * autres, et rend alors moins de résultats que demandé, ou de moins bons (mesures :
 * scripts/vector-bench/RAPPORT.md). L'index est donc écarté explicitement (IGNORE INDEX) : la
 * requête lit les morceaux du compte par l'index `user_id` et calcule toutes les distances.
 * (Le second critère de tri, `c.id`, qui rend l'ordre stable à distance égale, empêcherait déjà
 * MariaDB de prendre l'index ; IGNORE INDEX le dit sans dépendre de ce détail.)
 */
class VectorSearch
{
    /**
     * Plafond du nombre de morceaux renvoyés, quoi que demande l'appelant.
     */
    public const int MAX_RESULTS = 50;

    /**
     * Nom de l'index vectoriel créé par la migration de document_chunks.
     */
    public const string VECTOR_INDEX = 'document_chunks_embedding_vectorindex';

    /**
     * Variable de session qui porte le vecteur de la question le temps d'une recherche.
     */
    public const string QUERY_VARIABLE = '@memo_query_vector';

    /**
     * Colonnes lues pour construire un ChunkMatch (alias `c` = document_chunks, `d` = documents).
     */
    public const string MATCH_COLUMNS = 'c.id, c.document_id, d.title, c.position, c.content, c.start_offset, c.end_offset, c.section, '
        .'d.user_date, d.detected_date, d.created_at AS document_created_at';

    /**
     * Distance cosinus du morceau `c` à la question (variable de session, voir withQueryVector()).
     */
    public const string DISTANCE = 'VEC_DISTANCE_COSINE(c.embedding, '.self::QUERY_VARIABLE.')';

    public function __construct(private readonly VectorColumnDimension $vectorColumn) {}

    /**
     * Les morceaux les plus proches de la question, du plus proche au plus lointain.
     * Liste vide si l'utilisateur n'a aucun document indexé.
     *
     * @param  array<mixed>  $queryVector  Embedding de la question (préfixe de requête déjà appliqué).
     * @return list<ChunkMatch>
     *
     * @throws InvalidArgumentException Si le vecteur n'a pas la bonne taille ou contient autre chose que des nombres finis, ou si $limit < 1.
     */
    public function search(User $user, array $queryVector, int $limit): array
    {
        if ($limit < 1) {
            throw new InvalidArgumentException('Le nombre de morceaux demandés doit être au moins 1.');
        }

        return $this->withQueryVector($queryVector, fn (): array => self::toMatches(DB::selectFromWriteConnection(
            'SELECT '.self::MATCH_COLUMNS.', '.self::DISTANCE.' AS distance '
            .'FROM document_chunks c IGNORE INDEX ('.self::VECTOR_INDEX.') '
            .'JOIN documents d ON d.id = c.document_id AND d.user_id = c.user_id '
            .'WHERE c.user_id = ? AND d.user_id = ? AND c.embedding_model = ? AND d.indexed_at IS NOT NULL ORDER BY distance, c.id LIMIT ?',
            [$user->id, $user->id, (string) config('ai.embeddings.model'), min($limit, self::MAX_RESULTS)],
        )));
    }

    /**
     * Exécute $query avec le vecteur de la question dans la variable de session QUERY_VARIABLE
     * (lisible dans le SQL par DISTANCE), puis l'efface de la connexion, même en cas d'erreur.
     * La requête doit passer par DB::selectFromWriteConnection() : une connexion de lecture
     * séparée ne connaîtrait pas la variable (distances NULL, sans erreur).
     *
     * @template TResult
     *
     * @param  array<mixed>  $queryVector  Embedding de la question (préfixe de requête déjà appliqué).
     * @param  Closure(): TResult  $query
     * @return TResult
     *
     * @throws InvalidArgumentException Si le vecteur n'a pas la bonne taille ou contient autre chose que des nombres finis.
     */
    public function withQueryVector(array $queryVector, Closure $query): mixed
    {
        $dimensions = (int) config('ai.embeddings.dim');
        $this->assertValidVector($queryVector, $dimensions);
        $this->vectorColumn->assertMatches($dimensions);

        // Écrit VEC_FromText(?) dans la distance, le vecteur serait relu pour chaque ligne
        // (20 fois plus lent) : on le lit une fois, en valeur liée, dans une variable de session.
        DB::statement('SET '.self::QUERY_VARIABLE.' = VEC_FromText(?)', [json_encode($queryVector, JSON_THROW_ON_ERROR)]);

        try {
            return $query();
        } finally {
            // La connexion est réutilisée (worker, requêtes suivantes) : la question n'y reste pas.
            DB::statement('SET '.self::QUERY_VARIABLE.' = NULL');
        }
    }

    /**
     * Lignes lues avec MATCH_COLUMNS et une colonne `distance` → morceaux trouvés.
     *
     * @param  array<int, object>  $rows
     * @return list<ChunkMatch>
     */
    public static function toMatches(array $rows): array
    {
        return array_values(array_map(fn (object $row): ChunkMatch => new ChunkMatch(
            chunkId: (int) $row->id,
            documentId: (int) $row->document_id,
            documentTitle: (string) $row->title,
            position: (int) $row->position,
            content: (string) $row->content,
            startOffset: (int) $row->start_offset,
            endOffset: (int) $row->end_offset,
            section: $row->section === null ? null : (string) $row->section,
            // L'arrondi du float32 peut donner -1e-9 pour un vecteur identique : une distance n'est jamais négative.
            distance: max(0.0, (float) $row->distance),
            documentDate: DocumentDate::resolve(
                self::date($row->user_date),
                self::date($row->detected_date),
                // Colonnes timestamp écrites en UTC (config app.timezone) ; jour du dépôt pris dans le fuseau d'affichage.
                $row->document_created_at === null ? null : CarbonImmutable::parse((string) $row->document_created_at, 'UTC'),
            ),
        ), $rows));
    }

    private static function date(mixed $value): ?CarbonImmutable
    {
        return $value === null ? null : CarbonImmutable::parse((string) $value);
    }

    /**
     * @param  array<mixed>  $vector
     */
    private function assertValidVector(array $vector, int $dimensions): void
    {
        if (! array_is_list($vector) || count($vector) !== $dimensions) {
            throw new InvalidArgumentException("Le vecteur de la question doit contenir {$dimensions} nombres.");
        }

        $squaredNorm = 0.0;

        foreach ($vector as $value) {
            if (! (is_float($value) || is_int($value)) || ! is_finite((float) $value)) {
                throw new InvalidArgumentException('Le vecteur de la question ne doit contenir que des nombres finis.');
            }

            $squaredNorm += $value * $value;
        }

        // Un vecteur nul n'a pas de direction : MariaDB rendrait une distance NULL, lue comme 0.
        if ($squaredNorm === 0.0) {
            throw new InvalidArgumentException('Le vecteur de la question ne peut pas être nul.');
        }
    }
}
