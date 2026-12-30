<?php

declare(strict_types=1);

namespace Tests\Unit\RagEval;

use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use Scripts\RagEval\CorpusLoader;

require_once __DIR__.'/../../../scripts/rag-eval/autoload.php';

class CorpusLoaderTest extends TestCase
{
    public function test_a_folder_without_documents_is_refused_before_the_database_is_touched(): void
    {
        $this->expectException(InvalidArgumentException::class);

        CorpusLoader::load(__DIR__.'/aucun-corpus', 'banc@example.com', fn (string $line) => null);
    }
}
