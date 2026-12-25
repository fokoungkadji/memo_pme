<?php

declare(strict_types=1);

namespace Scripts\RagEval;

/**
 * Un chiffre mesuré sur plusieurs passes : valeur de chaque passe, moyenne, écart-type (d'échantillon,
 * n − 1), minimum et maximum. Sans valeur, tout est null.
 */
final readonly class Spread
{
    /**
     * @param  list<float>  $values
     */
    public function __construct(
        public array $values,
        public ?float $mean,
        public ?float $stdev,
        public ?float $min,
        public ?float $max,
    ) {}

    /**
     * @param  list<float>  $values
     */
    public static function of(array $values): self
    {
        if ($values === []) {
            return new self([], null, null, null, null);
        }

        $count = count($values);
        $mean = array_sum($values) / $count;
        $squares = array_sum(array_map(fn (float $value): float => ($value - $mean) ** 2, $values));

        return new self($values, $mean, $count > 1 ? sqrt($squares / ($count - 1)) : 0.0, min($values), max($values));
    }
}
