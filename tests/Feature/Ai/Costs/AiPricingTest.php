<?php

namespace Tests\Feature\Ai\Costs;

use App\Exceptions\ImmutableAiPricingException;
use App\Models\AiPricing;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use InvalidArgumentException;
use OverflowException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Une ligne de la grille tarifaire (tâche 22.1) : le calcul du coût en micro-euros (entiers, un seul
 * arrondi à la fin) et le fait qu'une ligne ne se modifie jamais.
 */
class AiPricingTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, array{int, int, int, int, int}>
     */
    public static function costCases(): array
    {
        return [
            // jetons en entrée, en sortie, prix d'entrée, prix de sortie (µ€ par million), coût attendu (µ€)
            'aucun token' => [0, 0, 430_000, 1_540_000, 0],
            'valeur exacte' => [1_000, 0, 430_000, 1_540_000, 430],
            'une requête type du chat' => [1_150, 45, 430_000, 1_540_000, 564],
            'un token à 0,43 est arrondi à zéro' => [1, 0, 430_000, 1_540_000, 0],
            'un token à 1,54 est arrondi à deux' => [0, 1, 430_000, 1_540_000, 2],
            'la moitié exacte est arrondie vers le haut' => [1, 0, 500_000, 0, 1],
            'un seul arrondi sur la somme (0,4 + 0,4 = 0,8, pas 0 + 0)' => [1, 1, 400_000, 400_000, 1],
            'prix nul' => [5_000, 5_000, 0, 0, 0],
            'un million de tokens' => [1_000_000, 1_000_000, 430_000, 1_540_000, 1_970_000],
        ];
    }

    #[DataProvider('costCases')]
    public function test_the_cost_is_computed_in_whole_micro_euros_with_a_single_rounding(
        int $inputTokens,
        int $outputTokens,
        int $inputPrice,
        int $outputPrice,
        int $expected,
    ): void {
        $pricing = new AiPricing;
        $pricing->forceFill(['input_price_micros' => $inputPrice, 'output_price_micros' => $outputPrice]);

        $this->assertSame($expected, $pricing->costMicros($inputTokens, $outputTokens));
    }

    public function test_a_calculation_that_would_overflow_is_refused_instead_of_wrapping_into_a_float(): void
    {
        $pricing = new AiPricing;
        $pricing->forceFill(['input_price_micros' => 4_000_000_000, 'output_price_micros' => 4_000_000_000]);

        $this->expectException(OverflowException::class);

        $pricing->costMicros(PHP_INT_MAX, PHP_INT_MAX);
    }

    public function test_a_negative_token_count_is_refused(): void
    {
        $pricing = new AiPricing;
        $pricing->forceFill(['input_price_micros' => 1, 'output_price_micros' => 1]);

        $this->expectException(InvalidArgumentException::class);

        $pricing->costMicros(-1, 0);
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function modelNames(): array
    {
        return [
            'nom simple' => ['llama3.2', 'llama3.2'],
            'étiquette latest retirée' => ['llama3.2:latest', 'llama3.2'],
            'autre étiquette gardée' => ['qwen2.5:1.5b', 'qwen2.5:1.5b'],
            'casse et espaces ignorés' => ['  Llama3.2:LATEST ', 'llama3.2'],
        ];
    }

    #[DataProvider('modelNames')]
    public function test_a_model_name_is_normalized(string $name, string $expected): void
    {
        $this->assertSame($expected, AiPricing::normalizeModel($name));
    }

    public function test_the_factory_makes_a_valid_whole_number_price(): void
    {
        $pricing = AiPricing::factory()->create();

        $this->assertIsInt($pricing->input_price_micros);
        $this->assertIsInt($pricing->output_price_micros);
        $this->assertInstanceOf(Carbon::class, $pricing->effective_from);
        $this->assertSame('EUR', $pricing->currency);
    }

    public function test_a_price_line_can_never_be_modified(): void
    {
        $pricing = AiPricing::factory()->create(['input_price_micros' => 100]);
        $pricing->input_price_micros = 999;

        try {
            $pricing->save();
            $this->fail('La modification d\'une ligne de la grille aurait dû être refusée.');
        } catch (ImmutableAiPricingException) {
            $this->assertSame(100, $pricing->fresh()->input_price_micros);
        }
    }

    public function test_a_price_line_can_never_be_deleted(): void
    {
        $pricing = AiPricing::factory()->create();

        try {
            $pricing->delete();
            $this->fail('La suppression d\'une ligne de la grille aurait dû être refusée.');
        } catch (ImmutableAiPricingException) {
            $this->assertTrue(AiPricing::query()->whereKey($pricing->id)->exists());
        }
    }

    public function test_no_field_is_mass_assignable(): void
    {
        $this->assertSame([], (new AiPricing)->getFillable());
        $this->assertSame(['*'], (new AiPricing)->getGuarded());
    }

    public function test_a_model_name_is_stored_normalized(): void
    {
        $pricing = AiPricing::factory()->create(['model' => 'Llama3.2:latest']);

        $this->assertSame('llama3.2', $pricing->model);
    }
}
