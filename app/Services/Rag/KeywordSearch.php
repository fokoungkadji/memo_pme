<?php

namespace App\Services\Rag;

use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Recherche par mots-clés (index FULLTEXT de document_chunks.content) dans les documents d'UN
 * utilisateur : complète la recherche vectorielle là où elle rate les mots exacts (montants,
 * noms propres, sigles). Mêmes filtres que VectorSearch, dans la requête : `user_id` sur le
 * morceau ET sur le document, document publié au moins une fois (`indexed_at`), modèle
 * d'embeddings courant.
 *
 * La question n'arrive dans le SQL que sous forme de mots-clés (KeywordQuery : lettres et
 * chiffres seulement), en valeur liée, et en mode langage naturel (aucun opérateur interprété).
 * Sans mot-clé utilisable, aucune requête n'est faite : liste vide. La distance cosinus à la
 * question est calculée aussi, pour que chaque morceau trouvé ait la même forme que par le sens.
 */
class KeywordSearch
{
    public function __construct(
        private readonly VectorSearch $vectorSearch,
        private readonly SynonymLexicon $lexicon = new SynonymLexicon,
    ) {}

    /**
     * Les morceaux qui contiennent les mots-clés de la question, du plus pertinent au moins
     * pertinent (score FULLTEXT de MariaDB).
     *
     * @param  array<mixed>  $queryVector  Embedding de la question, pour la distance de chaque morceau.
     * @return list<ChunkMatch>
     *
     * @throws InvalidArgumentException Si le vecteur est invalide ou si $limit < 1.
     * @throws QueryException Si MariaDB refuse la requête (index FULLTEXT absent, par exemple).
     */
    public function search(User $user, string $question, array $queryVector, int $limit): array
    {
        if ($limit < 1) {
            throw new InvalidArgumentException('Le nombre de morceaux demandés doit être au moins 1.');
        }

        $keywords = KeywordQuery::fromQuestion($question);

        return $keywords === null ? [] : $this->matching($user, $keywords, $queryVector, $limit);
    }

    /**
     * Recherche par les seuls équivalents des termes de la question (SynonymLexicon, docs/ai.md § 19),
     * une liste à part pour HybridChunkRetriever : mêlés aux mots de la question dans une même
     * requête, des équivalents fréquents (« facture », « gérant ») passaient devant les vrais
     * mots-clés. Aucune requête si la question n'a aucun terme connu.
     *
     * @param  list<float>  $queryVector
     * @return list<ChunkMatch>
     */
    public function searchSynonyms(User $user, string $question, array $queryVector, int $limit): array
    {
        if ($limit < 1) {
            throw new InvalidArgumentException('Le nombre de morceaux demandés doit être au moins 1.');
        }

        $keywords = KeywordQuery::fromQuestion(implode(' ', $this->lexicon->expansionsFor($question)));

        return $keywords === null ? [] : $this->matching($user, $keywords, $queryVector, $limit);
    }

    /**
     * @param  list<float>  $queryVector
     * @return list<ChunkMatch>
     */
    private function matching(User $user, KeywordQuery $keywords, array $queryVector, int $limit): array
    {
        $expression = $keywords->expression();

        return $this->vectorSearch->withQueryVector($queryVector, fn (): array => VectorSearch::toMatches(DB::selectFromWriteConnection(
            'SELECT '.VectorSearch::MATCH_COLUMNS.', '.VectorSearch::DISTANCE.' AS distance, '
            .'MATCH(c.content) AGAINST (? IN NATURAL LANGUAGE MODE) AS score '
            .'FROM document_chunks c '
            .'JOIN documents d ON d.id = c.document_id AND d.user_id = c.user_id '
            .'WHERE MATCH(c.content) AGAINST (? IN NATURAL LANGUAGE MODE) '
            .'AND c.user_id = ? AND d.user_id = ? AND c.embedding_model = ? AND d.indexed_at IS NOT NULL ORDER BY score DESC, c.id LIMIT ?',
            [$expression, $expression, $user->id, $user->id, (string) config('ai.embeddings.model'), min($limit, VectorSearch::MAX_RESULTS)],
        )));
    }
}
