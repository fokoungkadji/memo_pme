<?php

namespace Tests\Feature\Ai;

use App\Ai\Contracts\EmbeddingGenerator;
use App\Ai\Testing\FakeEmbeddingGenerator;
use InvalidArgumentException;
use PHPUnit\Framework\AssertionFailedError;
use Tests\TestCase;

class FakeEmbeddingGeneratorTest extends TestCase
{
    public function test_it_implements_the_contract(): void
    {
        $this->assertInstanceOf(EmbeddingGenerator::class, new FakeEmbeddingGenerator(dimensions: 8));
    }

    public function test_a_text_gives_a_unit_vector_of_the_configured_size(): void
    {
        $result = (new FakeEmbeddingGenerator(dimensions: 768))->embed('Conditions générales de vente');

        $this->assertSame(768, $result->dimensions());
        $this->assertSame(FakeEmbeddingGenerator::DEFAULT_MODEL, $result->model);
        $this->assertSame(4, $result->inputTokens);
        $this->assertEqualsWithDelta(1.0, sqrt(array_sum(array_map(fn (float $value): float => $value ** 2, $result->first()))), 1e-9);
    }

    public function test_the_same_text_always_gives_the_same_vector(): void
    {
        $first = (new FakeEmbeddingGenerator(dimensions: 16))->embed('Facture');
        $second = (new FakeEmbeddingGenerator(dimensions: 16))->embed('Facture');
        $other = (new FakeEmbeddingGenerator(dimensions: 16))->embed('Devis');

        $this->assertSame($first->first(), $second->first());
        $this->assertNotSame($first->first(), $other->first());
    }

    public function test_a_batch_gives_one_vector_per_text_in_order(): void
    {
        $fake = new FakeEmbeddingGenerator(dimensions: 16);

        $result = $fake->embedMany(['Devis', 'Facture', 'Contrat']);

        $this->assertCount(3, $result->vectors);
        $this->assertSame($fake->embed('Facture')->first(), $result->vectors[1]);
    }

    public function test_it_records_the_embedded_texts(): void
    {
        $fake = new FakeEmbeddingGenerator(dimensions: 8);
        $fake->assertNothingEmbedded();

        $fake->embedMany(['Devis', 'Facture']);
        $fake->embed('Question');

        $this->assertSame([['Devis', 'Facture'], ['Question']], $fake->calls());
        $fake->assertEmbedded('Facture');
    }

    public function test_assert_embedded_fails_for_a_text_never_sent(): void
    {
        $fake = new FakeEmbeddingGenerator(dimensions: 8);
        $fake->embed('Devis');

        $this->expectException(AssertionFailedError::class);

        $fake->assertEmbedded('Facture');
    }

    public function test_an_empty_batch_is_refused(): void
    {
        $this->expectException(InvalidArgumentException::class);

        (new FakeEmbeddingGenerator(dimensions: 8))->embedMany([]);
    }

    public function test_a_blank_text_is_refused_like_the_real_adapter(): void
    {
        $fake = new FakeEmbeddingGenerator(dimensions: 8);

        try {
            $fake->embedMany(['Un texte', " \n "]);
            $this->fail('Un texte vide aurait dû être refusé.');
        } catch (InvalidArgumentException) {
            $fake->assertNothingEmbedded();
        }
    }
}
