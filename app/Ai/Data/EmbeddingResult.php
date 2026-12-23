<?php

namespace App\Ai\Data;

use InvalidArgumentException;

/**
 * Vecteurs calculés par le modèle d'embeddings, dans l'ordre des textes envoyés.
 * Les tokens sont ceux que le fournisseur annonce (null s'il ne les donne pas) ;
 * la durée est en millisecondes.
 */
final readonly class EmbeddingResult
{
    /**
     * @param  list<list<float>>  $vectors
     */
    public function __construct(
        public array $vectors,
        public string $model,
        public ?int $inputTokens,
        public int $durationMs,
    ) {
        if ($vectors === [] || $vectors[0] === []) {
            throw new InvalidArgumentException('Un résultat d\'embeddings contient au moins un vecteur non vide.');
        }

        $dimensions = count($vectors[0]);

        foreach ($vectors as $vector) {
            if (count($vector) !== $dimensions) {
                throw new InvalidArgumentException('Tous les vecteurs d\'un résultat d\'embeddings ont la même taille.');
            }
        }

        if (($inputTokens ?? 0) < 0 || $durationMs < 0) {
            throw new InvalidArgumentException('Les tokens et la durée d\'un calcul d\'embeddings ne peuvent pas être négatifs.');
        }
    }

    /**
     * Le vecteur du premier texte (le seul, pour `embed()`).
     *
     * @return list<float>
     */
    public function first(): array
    {
        return $this->vectors[0];
    }

    public function dimensions(): int
    {
        return count($this->vectors[0]);
    }
}
