<?php

namespace App\Ai\Testing;

use App\Ai\Contracts\EmbeddingGenerator;
use App\Ai\Data\EmbeddingResult;
use InvalidArgumentException;
use PHPUnit\Framework\Assert;

/**
 * Faux modèle d'embeddings (EMBED_PROVIDER=fake) : aucun appel réseau, et chaque
 * texte donne toujours le même vecteur unitaire (tiré de son empreinte SHA-256),
 * de la taille demandée. Les textes envoyés sont enregistrés pour les tests.
 */
final class FakeEmbeddingGenerator implements EmbeddingGenerator
{
    public const string DEFAULT_MODEL = 'fake-embed';

    private const int MAX_UINT32 = 4_294_967_295;

    /** @var list<list<string>> */
    private array $calls = [];

    public function __construct(
        private readonly int $dimensions,
        private readonly string $model = self::DEFAULT_MODEL,
    ) {
        if ($dimensions < 1) {
            throw new InvalidArgumentException('Un vecteur a au moins une dimension.');
        }
    }

    public function embed(string $text): EmbeddingResult
    {
        return $this->embedMany([$text]);
    }

    public function embedMany(array $texts): EmbeddingResult
    {
        if ($texts === []) {
            throw new InvalidArgumentException('Il faut au moins un texte pour calculer des embeddings.');
        }

        $this->calls[] = $texts;

        return new EmbeddingResult(
            vectors: array_map($this->vectorFor(...), $texts),
            model: $this->model,
            inputTokens: (int) preg_match_all('/[\p{L}\p{N}]+/u', implode(' ', $texts)),
            durationMs: 0,
        );
    }

    /**
     * Textes reçus, un tableau par appel.
     *
     * @return list<list<string>>
     */
    public function calls(): array
    {
        return $this->calls;
    }

    public function assertEmbedded(string $text): void
    {
        Assert::assertContains($text, array_merge(...$this->calls), "Le texte « {$text} » n’a pas été envoyé au modèle d’embeddings.");
    }

    public function assertNothingEmbedded(): void
    {
        Assert::assertSame([], $this->calls, 'Un texte a été envoyé au modèle d’embeddings.');
    }

    /**
     * @return list<float>
     */
    private function vectorFor(string $text): array
    {
        $values = [];

        for ($block = 0; count($values) < $this->dimensions; $block++) {
            foreach (unpack('N*', hash('sha256', "{$text}|{$block}", true)) ?: [] as $number) {
                $values[] = $number / self::MAX_UINT32 * 2 - 1;
            }
        }

        $values = array_slice($values, 0, $this->dimensions);
        $length = sqrt(array_sum(array_map(fn (float $value): float => $value ** 2, $values)));

        return array_map(fn (float $value): float => $value / $length, $values);
    }
}
