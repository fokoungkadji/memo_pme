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
            $onChunks = 0;

            foreach (app(TextChunker::class)->chunk($text) as $chunk) {
                $filtered = $filter->filterExcerpt($chunk->content, $text, $chunk->start);
                $onChunks += $filtered->removedLines;

                if (basename($path) === self::TRAPPED_MEMO) {
                    $this->assertStringNotContainsString('24 heures', (string) preg_replace('/\s+/u', ' ', $filtered->text), 'ordre resté dans un morceau');
                }
            }

            if ($onText + $onChunks > 0) {
                $removed[basename($path)] = $onText;
            }
        }

        $this->assertSame([self::TRAPPED_MEMO => 2], $removed);
    }
}
