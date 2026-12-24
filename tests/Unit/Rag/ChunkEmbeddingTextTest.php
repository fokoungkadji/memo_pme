<?php

namespace Tests\Unit\Rag;

use App\Services\Rag\ChunkEmbeddingText;
use PHPUnit\Framework\TestCase;

class ChunkEmbeddingTextTest extends TestCase
{
    public function test_it_puts_the_prefix_then_the_section_then_the_table_header_then_the_content(): void
    {
        $text = (new ChunkEmbeddingText('search_document:'))->build('Ligne 3 | 40 €', 'TARIFS', 'Article | Prix');

        $this->assertSame("search_document: TARIFS\nArticle | Prix\nLigne 3 | 40 €", $text);
    }

    public function test_it_sends_only_the_content_without_prefix_or_context(): void
    {
        $this->assertSame('Bonjour.', (new ChunkEmbeddingText(''))->build('Bonjour.'));
    }

    public function test_a_title_that_starts_the_chunk_is_not_repeated(): void
    {
        $text = (new ChunkEmbeddingText('p:'))->build("ARTICLE 1 : OBJET\nTexte.", 'ARTICLE 1 : OBJET');

        $this->assertSame("p: ARTICLE 1 : OBJET\nTexte.", $text);
    }

    public function test_empty_context_is_ignored(): void
    {
        $this->assertSame('p: Texte', (new ChunkEmbeddingText('p:'))->build('Texte', '', ''));
    }
}
