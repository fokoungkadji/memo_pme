<?php

namespace App\Services\Rag\Answering;

use App\Models\Document;
use App\Services\Rag\ChunkMatch;

/**
 * Texte du document autour d'un morceau, pour que le filtre des ordres lise des lignes entières. Une
 * fenêtre bornée, jamais le document entier, et seulement pour le compte qui pose la question.
 */
class ChunkSurroundings
{
    private const int CHARACTERS_AROUND = 2000;

    /**
     * La fenêtre et la place du morceau dedans, ou null si le texte ne correspond plus au morceau
     * (document réextrait depuis son indexation).
     *
     * @return array{string, int}|null
     */
    public function around(?int $userId, ChunkMatch $match): ?array
    {
        $from = max(0, $match->startOffset - self::CHARACTERS_AROUND);
        $length = $match->endOffset - $from + self::CHARACTERS_AROUND;

        $window = Document::query()
            ->whereKey($match->documentId)
            ->where('user_id', $userId)
            ->selectRaw('SUBSTRING(extracted_text, ?, ?) as excerpt', [$from + 1, $length])
            ->value('excerpt');

        $offset = $match->startOffset - $from;

        if ($window === null || mb_substr($window, $offset, mb_strlen($match->content)) !== $match->content) {
            return null;
        }

        return [$window, $offset];
    }
}
