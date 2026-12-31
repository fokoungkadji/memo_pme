<?php

namespace App\Models;

use App\Exceptions\ImmutableAiPricingException;
use Database\Factories\AiPricingFactory;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use InvalidArgumentException;
use OverflowException;

/**
 * Une ligne de la grille tarifaire de l'IA (docs/ai.md § 26) : le prix d'un modèle, en entrée et en sortie,
 * à partir d'une date d'effet. Les prix sont des entiers en micro-euros pour un million de tokens
 * (430 000 = 0,43 € le million) : jamais de virgule flottante.
 *
 * Une ligne est immuable : modifier un prix ajoute une ligne avec une nouvelle date d'effet, l'ancienne
 * reste (les coûts déjà enregistrés pointent vers la ligne qui a servi). Aucun champ n'est assignable en
 * masse : le serveur écrit la ligne en entier (`forceFill` ou factory).
 *
 * @property int $id
 * @property string $model
 * @property int $input_price_micros
 * @property int $output_price_micros
 * @property string $currency
 * @property Carbon $effective_from
 */
#[Table('ai_pricing')]
class AiPricing extends Model
{
    /** @use HasFactory<AiPricingFactory> */
    use HasFactory;

    /**
     * Nombre de tokens dans l'unité de prix (un million).
     */
    private const int MILLION = 1_000_000;

    protected static function booted(): void
    {
        static::saving(function (AiPricing $pricing): void {
            $pricing->model = self::normalizeModel($pricing->model);
        });

        static::updating(function (): void {
            throw ImmutableAiPricingException::forUpdate();
        });

        static::deleting(function (): void {
            throw ImmutableAiPricingException::forDeletion();
        });
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'input_price_micros' => 'integer',
            'output_price_micros' => 'integer',
            'effective_from' => 'datetime',
        ];
    }

    /**
     * Le nom de modèle tel que la grille le range : sans espaces autour, en minuscules, sans l'étiquette
     * « :latest » (Ollama écrit `llama3.2` ou `llama3.2:latest` pour le même modèle).
     */
    public static function normalizeModel(string $model): string
    {
        $name = mb_strtolower(trim($model));

        return str_ends_with($name, ':latest') ? substr($name, 0, -strlen(':latest')) : $name;
    }

    /**
     * Coût en micro-euros de ce nombre de tokens : (entrée × prix d'entrée + sortie × prix de sortie)
     * divisé par un million, arrondi UNE seule fois à la fin, à l'entier le plus proche (la moitié vers
     * le haut). Un arrondi par terme fausserait la somme (0,4 + 0,4 donnerait 0 au lieu de 1).
     *
     * @throws InvalidArgumentException si un nombre de tokens est négatif
     * @throws OverflowException si le calcul dépasse la taille d'un entier
     */
    public function costMicros(int $inputTokens, int $outputTokens): int
    {
        if ($inputTokens < 0 || $outputTokens < 0) {
            throw new InvalidArgumentException('Un nombre de tokens ne peut pas être négatif.');
        }

        $input = self::multiply($inputTokens, $this->input_price_micros);
        $output = self::multiply($outputTokens, $this->output_price_micros);
        $half = intdiv(self::MILLION, 2);

        // Au-delà de PHP_INT_MAX, PHP passerait en silence en nombre flottant : on refuse avant d'additionner.
        if ($output > PHP_INT_MAX - $input - $half) {
            throw new OverflowException('Le coût dépasse ce qu\'un entier peut représenter.');
        }

        $sum = $input + $output;

        return intdiv($sum + $half, self::MILLION);
    }

    /**
     * Produit de deux entiers positifs, refusé s'il dépasse la taille d'un entier.
     *
     * @throws OverflowException
     */
    private static function multiply(int $tokens, int $price): int
    {
        if ($price > 0 && $tokens > intdiv(PHP_INT_MAX, $price)) {
            throw new OverflowException('Le coût dépasse ce qu\'un entier peut représenter.');
        }

        return $tokens * $price;
    }
}
