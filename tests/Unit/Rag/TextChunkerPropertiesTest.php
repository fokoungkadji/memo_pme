<?php

namespace Tests\Unit\Rag;

use App\Ai\Data\DocumentChunk;
use App\Services\Rag\TextChunker;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Tests de propriétés : des textes tirés au hasard (graine fixe, affichée en cas
 * d'échec) doivent toujours respecter les règles du découpage.
 */
class TextChunkerPropertiesTest extends TestCase
{
    private const TARGET = 120;

    private const MAX = 240;

    private const OVERLAP = 40;

    /**
     * @return array<string, array{int}>
     */
    public static function seeds(): array
    {
        $cases = [];
        for ($seed = 1; $seed <= 60; $seed++) {
            $cases["graine $seed"] = [$seed];
        }

        return $cases;
    }

    #[DataProvider('seeds')]
    public function test_chunks_respect_the_rules_on_random_texts(int $seed): void
    {
        $text = $this->randomText($seed, withLongWords: $seed % 5 === 0);
        $chunks = (new TextChunker(self::TARGET, self::MAX, self::OVERLAP))->chunk($text);
        $characters = mb_str_split($text);
        $label = "graine $seed";

        $this->assertNotEmpty($chunks, $label);
        $previous = null;
        foreach ($chunks as $position => $chunk) {
            $this->assertInstanceOf(DocumentChunk::class, $chunk);
            $this->assertSame($position, $chunk->index, $label);
            $this->assertLessThanOrEqual(self::MAX, mb_strlen($chunk->content), "$label : morceau $position trop long");
            $this->assertSame($chunk->content, mb_substr($text, $chunk->start, $chunk->end - $chunk->start), "$label : positions du morceau $position");
            $this->assertSame($chunk->content, trim($chunk->content), $label);
            $this->assertNotSame('', $chunk->content, $label);

            if ($seed % 5 !== 0) {
                $before = $characters[$chunk->start - 1] ?? null;
                $after = $characters[$chunk->end] ?? null;
                $this->assertTrue($before === null || ctype_space($before) || $this->isSpace($before), "$label : morceau $position coupé dans un mot (avant)");
                $this->assertTrue($after === null || $this->isSpace($after), "$label : morceau $position coupé dans un mot (après)");
            }

            if ($previous !== null) {
                $this->assertGreaterThan($previous->start, $chunk->start, "$label : ordre des débuts");
                $this->assertGreaterThan($previous->end, $chunk->end, "$label : ordre des fins");
                $this->assertLessThanOrEqual(self::OVERLAP, $previous->end - $chunk->start, "$label : chevauchement trop grand");
                if ($chunk->start >= $previous->end) {
                    $this->assertTrue($this->isBlank(array_slice($characters, $previous->end, $chunk->start - $previous->end)), "$label : texte perdu entre $position-1 et $position");
                }
            }
            $previous = $chunk;
        }

        $this->assertTrue($this->isBlank(array_slice($characters, 0, $chunks[0]->start)), "$label : début perdu");
        $this->assertTrue($this->isBlank(array_slice($characters, $previous->end)), "$label : fin perdue");
    }

    #[DataProvider('seeds')]
    public function test_the_same_text_always_gives_the_same_chunks(int $seed): void
    {
        $text = $this->randomText($seed, withLongWords: false);
        $chunker = new TextChunker(self::TARGET, self::MAX, self::OVERLAP);

        $this->assertEquals($chunker->chunk($text), $chunker->chunk($text));
    }

    public function test_a_text_of_one_megabyte_is_chunked_quickly(): void
    {
        $paragraph = 'Le présent contrat est conclu entre M. Dupont et la S.A. Martin, pour un montant de 1 250,00 € HT. '
            ."Il prend effet le 12/03/2026 😀.\nNom | Ville | Montant\nAlice | Lyon | 1 200,00 €\n\n";
        $text = str_repeat($paragraph, (int) ceil(1_048_576 / strlen($paragraph)));
        $this->assertGreaterThanOrEqual(1_048_576, strlen($text));

        $start = hrtime(true);
        $chunks = (new TextChunker(500, 1000, 80))->chunk($text);
        $seconds = (hrtime(true) - $start) / 1e9;

        $this->assertGreaterThan(1500, count($chunks));
        $this->assertLessThan(5.0, $seconds, sprintf('1 Mo découpé en %.2f s', $seconds));
    }

    private function isSpace(string $character): bool
    {
        return preg_match('/^\s$/u', $character) === 1;
    }

    /**
     * @param  list<string>  $characters
     */
    private function isBlank(array $characters): bool
    {
        return trim(implode('', $characters)) === '';
    }

    private function randomText(int $seed, bool $withLongWords): string
    {
        mt_srand($seed);
        $words = ['contrat', 'client', 'été', 'forêt', 'garçon', '😀', 'M.', 'Mme', 'art.', '12', '1,5', '1 250,00', '€', 'n°', 'etc.', 'Paris', 'délai', 'à', 'où', 'facture', '日本語'];
        $pick = static fn (array $list): string => $list[mt_rand(0, count($list) - 1)];
        $sentence = static function () use ($words, $pick): string {
            $length = mt_rand(3, 30);
            $parts = [];
            for ($i = 0; $i < $length; $i++) {
                $parts[] = $pick($words);
            }

            return ucfirst(implode(' ', $parts)).$pick(['.', '.', '!', '?', '…']);
        };

        $blocks = [];
        for ($n = mt_rand(8, 25); $n > 0; $n--) {
            $kind = mt_rand(1, 10);
            if ($kind <= 5) {
                $blocks[] = implode(' ', array_map($sentence, range(1, mt_rand(1, 6))));
            } elseif ($kind === 6) {
                $blocks[] = $pick(['1. Introduction', 'ARTICLE 3', 'Conditions :', 'CONCLUSION']);
            } elseif ($kind <= 8) {
                $rows = ['Nom | Ville | Montant'];
                for ($r = mt_rand(2, 14); $r > 0; $r--) {
                    $rows[] = implode(' | ', [$pick($words).' '.$pick($words), $pick(['Lyon', 'Lille', 'Nantes']), mt_rand(1, 9999).',00 €']);
                }
                $blocks[] = implode("\n", $rows);
            } else {
                $items = [];
                for ($r = mt_rand(2, 8); $r > 0; $r--) {
                    $items[] = $pick(['•', '-', '1.']).' '.$sentence();
                }
                $blocks[] = implode("\n", $items);
            }
            if ($withLongWords && mt_rand(1, 3) === 1) {
                $blocks[] = 'https://exemple.fr/'.str_repeat('abc/', mt_rand(70, 120));
            }
        }

        $text = implode("\n\n", $blocks);

        return $seed % 3 === 0 ? str_replace("\n", "\r\n", $text) : $text;
    }
}
