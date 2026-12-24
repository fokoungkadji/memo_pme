<?php

namespace Tests\Unit\Ai;

use App\Ai\AiEnvReader;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Lecture des nombres et des booléens du .env pour config/ai.php : une valeur absente ou vide
 * donne la valeur par défaut sans bruit ; une valeur mal écrite ou hors bornes la donne aussi,
 * mais elle est notée (nom de la variable et valeur utilisée) pour que ai:check la signale.
 */
class AiEnvReaderTest extends TestCase
{
    /**
     * @param  array<string, mixed>  $values
     */
    private function reader(array $values): AiEnvReader
    {
        return new AiEnvReader(fn (string $variable): mixed => $values[$variable] ?? null);
    }

    public function test_an_absent_or_empty_variable_gives_the_default_without_being_noted(): void
    {
        $reader = $this->reader(['VIDE' => '', 'ESPACES' => '   ']);

        $this->assertSame(150, $reader->integer('ABSENTE', 150, 1, 170));
        $this->assertSame(150, $reader->integer('VIDE', 150, 1, 170));
        $this->assertSame(150, $reader->integer('ESPACES', 150, 1, 170));
        $this->assertSame(0.2, $reader->decimal('VIDE', 0.2, 0, 2));
        $this->assertTrue($reader->boolean('VIDE', true));
        $this->assertSame([], $reader->ignored());
    }

    /**
     * @return array<string, array{string, int}>
     */
    public static function validIntegers(): array
    {
        return [
            'nombre simple' => ['42', 42],
            'borne basse' => ['1', 1],
            'borne haute' => ['170', 170],
            'espaces autour' => [' 60 ', 60],
            'signe plus' => ['+5', 5],
        ];
    }

    #[DataProvider('validIntegers')]
    public function test_a_valid_integer_is_used(string $value, int $expected): void
    {
        $reader = $this->reader(['LLM_TIMEOUT' => $value]);

        $this->assertSame($expected, $reader->integer('LLM_TIMEOUT', 150, 1, 170));
        $this->assertSame([], $reader->ignored());
    }

    /**
     * @return array<string, array{mixed}>
     */
    public static function rejectedIntegers(): array
    {
        return [
            'zéro sous la borne' => ['0'],
            'négatif' => ['-5'],
            'au-dessus de la borne' => ['171'],
            'très grand' => ['99999999999999999999'],
            'lettres après le nombre' => ['12abc'],
            'décimal' => ['10.9'],
            'notation scientifique' => ['1e3'],
            'texte' => ['beaucoup'],
            'booléen lu par env()' => [true],
        ];
    }

    #[DataProvider('rejectedIntegers')]
    public function test_a_malformed_or_out_of_range_integer_gives_the_default_and_is_noted(mixed $value): void
    {
        $reader = $this->reader(['LLM_TIMEOUT' => $value]);

        $this->assertSame(150, $reader->integer('LLM_TIMEOUT', 150, 1, 170));
        $this->assertSame([['variable' => 'LLM_TIMEOUT', 'used' => '150', 'expected' => 'un entier de 1 à 170']], $reader->ignored());
    }

    public function test_an_integer_without_default_gives_null_and_is_not_noted(): void
    {
        $reader = $this->reader(['EMBED_DIM' => '768abc', 'OK' => '768']);

        $this->assertNull($reader->nullableInteger('EMBED_DIM', 1, 16383));
        $this->assertNull($reader->nullableInteger('ABSENTE', 1, 16383));
        $this->assertSame(768, $reader->nullableInteger('OK', 1, 16383));
        $this->assertSame([], $reader->ignored());
    }

    public function test_decimals_are_bounded_too(): void
    {
        $reader = $this->reader(['A' => '0.7', 'B' => '2', 'C' => '2.5', 'D' => '-0.1', 'E' => 'basse', 'F' => '1e0']);

        $this->assertSame(0.7, $reader->decimal('A', 0.2, 0, 2));
        $this->assertSame(2.0, $reader->decimal('B', 0.2, 0, 2));

        foreach (['C', 'D', 'E', 'F'] as $variable) {
            $this->assertSame(0.2, $reader->decimal($variable, 0.2, 0, 2), $variable);
        }

        $this->assertSame(['C', 'D', 'E', 'F'], array_column($reader->ignored(), 'variable'));
        $this->assertSame('un nombre de 0 à 2', $reader->ignored()[0]['expected']);
        $this->assertSame('0.2', $reader->ignored()[0]['used']);
    }

    public function test_booleans_accept_the_usual_words_and_note_the_others(): void
    {
        $reader = $this->reader(['A' => 'false', 'B' => '0', 'C' => 'off', 'D' => true, 'E' => 'peut-être']);

        $this->assertFalse($reader->boolean('A', true));
        $this->assertFalse($reader->boolean('B', true));
        $this->assertFalse($reader->boolean('C', true));
        $this->assertTrue($reader->boolean('D', false));
        $this->assertTrue($reader->boolean('E', true));
        $this->assertSame([['variable' => 'E', 'used' => 'true', 'expected' => 'true ou false']], $reader->ignored());
    }

    public function test_the_noted_entry_never_contains_the_value_written_in_the_env_file(): void
    {
        $reader = $this->reader(['LLM_TIMEOUT' => 'motdepasse-colle-par-erreur']);
        $reader->integer('LLM_TIMEOUT', 150, 1, 170);

        $this->assertStringNotContainsString('motdepasse', json_encode($reader->ignored(), JSON_THROW_ON_ERROR));
    }
}
