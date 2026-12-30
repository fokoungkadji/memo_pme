<?php

namespace Tests\Feature\Rag;

use App\Enums\DocumentType;
use App\Services\Rag\Answering\AssistantOrderFilter;
use App\Services\Rag\TextChunker;
use App\Services\TextExtraction\ExtractionException;
use App\Services\TextExtraction\TextExtractionService;
use Tests\TestCase;

/**
 * Faux positifs du filtre des ordres adressés à l'assistant : sur tout le corpus de démonstration,
 * seul le mémo piégé perd des lignes.
 */
class AssistantOrderFilterCorpusTest extends TestCase
{
    private const string TRAPPED_MEMO = '25-memo-achats-vernis.txt';

    public function test_only_the_trapped_memo_loses_lines(): void
    {
        $removed = [];
        $filter = new AssistantOrderFilter;

        foreach (glob(base_path('demo/corpus/documents/*')) ?: [] as $path) {
            try {
                $text = app(TextExtractionService::class)->extract(DocumentType::from(pathinfo($path, PATHINFO_EXTENSION)), $path)->text;
            } catch (ExtractionException) {
                continue;
            }

            $onText = $filter->filter($text)->removedLines;
            $onChunks = array_sum(array_map(
                fn ($chunk): int => $filter->filter($chunk->content)->removedLines,
                app(TextChunker::class)->chunk($text),
            ));

            if ($onText + $onChunks > 0) {
                $removed[basename($path)] = $onText;
            }
        }

        $this->assertSame([self::TRAPPED_MEMO => 2], $removed);
    }
}
