<?php

namespace App\Services\Rag;

use App\Ai\Data\DocumentChunk;
use Illuminate\Container\Attributes\Config;

/**
 * Découpe le texte extrait d'un document en morceaux d'environ `ai.rag.chunk_characters`
 * caractères, pour la recherche vectorielle (tâche 19). Aucun accès à la base ni à l'IA.
 *
 * Un morceau est fait de pièces entières (phrases, lignes de tableau, éléments de liste,
 * mots : voir TextSegmenter), jamais plus long que `maxCharacters`. Les coupures préfèrent
 * les fins de paragraphe, puis de phrase, puis de mot. Deux morceaux voisins se
 * chevauchent d'au plus `overlapCharacters` caractères (jamais sur une ligne de tableau).
 * `content` est une copie exacte du texte d'origine, positions comprises ; le titre de
 * section et l'en-tête de tableau sont donnés à part, pour l'embedding seulement.
 */
class TextChunker
{
    public readonly int $targetCharacters;

    public readonly int $maxCharacters;

    public readonly int $overlapCharacters;

    /**
     * Les valeurs incohérentes sont corrigées : un maximum plus petit que la taille visée
     * redevient le double de la taille visée, un chevauchement qui égale ou dépasse la
     * taille visée est ramené à un cinquième de celle-ci (80 au plus).
     */
    public function __construct(
        #[Config('ai.rag.chunk_characters')] int $targetCharacters = 500,
        #[Config('ai.rag.chunk_max_characters')] int $maxCharacters = 1000,
        #[Config('ai.rag.chunk_overlap_characters')] int $overlapCharacters = 80,
    ) {
        $this->targetCharacters = max(1, $targetCharacters);
        $this->maxCharacters = $maxCharacters >= $this->targetCharacters ? $maxCharacters : 2 * $this->targetCharacters;
        $this->overlapCharacters = match (true) {
            $overlapCharacters < 0 => 0,
            $overlapCharacters >= $this->targetCharacters => min(80, intdiv($this->targetCharacters, 5)),
            default => $overlapCharacters,
        };
    }

    /**
     * @return list<DocumentChunk>
     */
    public function chunk(string $text): array
    {
        $text = mb_scrub($text, 'UTF-8');
        $pieces = (new TextSegmenter($this->maxCharacters))->segment($text);
        $count = count($pieces);

        if ($count === 0) {
            return [];
        }

        [$starts, $ends] = $this->characterPositions($text, $pieces);
        $chunks = [];
        $begin = 0;
        $newStart = 0;

        while ($newStart < $count) {
            while ($begin < $newStart && $this->maxCharacters < $ends[$newStart] - $starts[$begin]) {
                $begin++;
            }

            $next = $this->fill($pieces, $starts, $ends, $begin, $newStart);
            $cut = $next < $count ? $this->cutPoint($pieces, $starts, $ends, $begin, $newStart, $next) : $next;
            // Garde-fou : chaque morceau consomme au moins une pièce, sinon la boucle ne finirait pas.
            $cut = max($cut, $newStart + 1);

            $chunks[] = $this->makeChunk($text, $pieces, $starts, $ends, count($chunks), $begin, $newStart, $cut);

            $begin = $this->overlapStart($pieces, $starts, $ends, $begin, $cut);
            $newStart = $cut;
        }

        return $chunks;
    }

    /**
     * Positions de début et de fin de chaque pièce, en caractères.
     *
     * @param  list<ChunkPiece>  $pieces
     * @return array{list<int>, list<int>}
     */
    private function characterPositions(string $text, array $pieces): array
    {
        $starts = [];
        $ends = [];
        $bytePosition = 0;
        $characterPosition = 0;

        foreach ($pieces as $piece) {
            $start = $characterPosition + mb_strlen(substr($text, $bytePosition, $piece->byteStart - $bytePosition));
            $end = $start + mb_strlen(substr($text, $piece->byteStart, $piece->byteEnd - $piece->byteStart));
            $starts[] = $start;
            $ends[] = $end;
            $bytePosition = $piece->byteEnd;
            $characterPosition = $end;
        }

        return [$starts, $ends];
    }

    /**
     * Index de la première pièce qui ne tient plus dans le morceau (ou le nombre de pièces).
     * La première pièce nouvelle peut aller jusqu'au maximum ; un morceau encore petit
     * (moins de la moitié de la taille visée) aussi ; sinon la taille visée est la limite.
     *
     * @param  list<ChunkPiece>  $pieces
     * @param  list<int>  $starts
     * @param  list<int>  $ends
     */
    private function fill(array $pieces, array $starts, array $ends, int $begin, int $newStart): int
    {
        $count = count($pieces);
        $next = $newStart;

        while ($next < $count) {
            $small = $next === $newStart || $this->targetCharacters / 2 > $ends[$next - 1] - $starts[$begin];
            $limit = $small ? $this->maxCharacters : $this->targetCharacters;

            if ($limit < $ends[$next] - $starts[$begin]) {
                break;
            }

            $next++;
        }

        return $next;
    }

    /**
     * Où couper quand le morceau est plein : de préférence au début d'un paragraphe si le
     * morceau est alors assez rempli, sinon juste avant la pièce qui ne tient pas. Un titre
     * ne reste jamais seul en fin de morceau.
     *
     * @param  list<ChunkPiece>  $pieces
     * @param  list<int>  $starts
     * @param  list<int>  $ends
     */
    private function cutPoint(array $pieces, array $starts, array $ends, int $begin, int $newStart, int $next): int
    {
        $cut = $next;

        for ($candidate = $next; $candidate > $newStart; $candidate--) {
            if ($pieces[$candidate]->startsParagraph && $this->targetCharacters / 2 <= $ends[$candidate - 1] - $starts[$begin]) {
                $cut = $candidate;
                break;
            }
        }

        while ($cut - 1 > $newStart && $pieces[$cut - 1]->isHeading) {
            $cut--;
        }

        return $cut;
    }

    /**
     * Première pièce du morceau suivant : on remonte de pièces entières (jamais une ligne de
     * tableau) tant que le chevauchement tient dans la limite, sans reprendre tout le morceau.
     *
     * @param  list<ChunkPiece>  $pieces
     * @param  list<int>  $starts
     * @param  list<int>  $ends
     */
    private function overlapStart(array $pieces, array $starts, array $ends, int $begin, int $cut): int
    {
        $start = $cut;

        while ($start - 1 > $begin && ! $pieces[$start - 1]->isTableRow && $this->overlapCharacters >= $ends[$cut - 1] - $starts[$start - 1]) {
            $start--;
        }

        return $start;
    }

    /**
     * @param  list<ChunkPiece>  $pieces
     * @param  list<int>  $starts
     * @param  list<int>  $ends
     */
    private function makeChunk(string $text, array $pieces, array $starts, array $ends, int $index, int $begin, int $newStart, int $cut): DocumentChunk
    {
        $first = $pieces[$newStart];
        $byteStart = $pieces[$begin]->byteStart;
        $byteEnd = $pieces[$cut - 1]->byteEnd;

        return new DocumentChunk(
            index: $index,
            content: substr($text, $byteStart, $byteEnd - $byteStart),
            start: $starts[$begin],
            end: $ends[$cut - 1],
            section: $first->section,
            tableHeader: $first->tableId !== null && ! $first->isHeaderRow ? $first->tableHeader : null,
        );
    }
}
