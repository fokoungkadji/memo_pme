<?php

namespace App\Ai;

use Closure;

/**
 * Lit les nombres et les booléens du .env pour config/ai.php.
 *
 * Une variable absente ou vide donne la valeur par défaut. Une valeur mal écrite (« 12abc »,
 * « 10.9 » pour un entier, « 1e3 ») ou hors bornes la donne aussi, et elle est notée dans
 * `ignored()` : nom de la variable, valeur réellement utilisée, valeurs acceptées. La valeur
 * écrite dans le .env n'est jamais recopiée (elle pourrait être un secret collé par erreur).
 * config/ai.php range cette liste sous `ai.ignored_variables` ; ai:check l'affiche.
 */
final class AiEnvReader
{
    /** @var list<array{variable: string, used: string, expected: string}> */
    private array $ignored = [];

    /** @var Closure(string): mixed */
    private readonly Closure $source;

    /**
     * @param  (Closure(string): mixed)|null  $source  Lecture d'une variable ; par défaut env().
     */
    public function __construct(?Closure $source = null)
    {
        $this->source = $source ?? static fn (string $variable): mixed => env($variable);
    }

    public function integer(string $variable, int $default, int $min, int $max): int
    {
        $value = $this->readInteger($variable, $min, $max);

        if ($value === false) {
            $this->note($variable, (string) $default, "un entier de {$min} à {$max}");

            return $default;
        }

        return $value ?? $default;
    }

    /**
     * Entier sans valeur par défaut (EMBED_DIM) : absent, mal écrit ou hors bornes donne null,
     * que AiConfiguration refuse avec son propre message.
     */
    public function nullableInteger(string $variable, int $min, int $max): ?int
    {
        $value = $this->readInteger($variable, $min, $max);

        return $value === false ? null : $value;
    }

    public function decimal(string $variable, float $default, float $min, float $max): float
    {
        $raw = $this->raw($variable);

        if ($raw === null) {
            return $default;
        }

        if (is_string($raw) && preg_match('/^[+-]?(\d+(\.\d*)?|\.\d+)$/', $raw) === 1 && (float) $raw >= $min && (float) $raw <= $max) {
            return (float) $raw;
        }

        $this->note($variable, (string) $default, 'un nombre de '.$this->number($min).' à '.$this->number($max));

        return $default;
    }

    public function boolean(string $variable, bool $default): bool
    {
        $raw = $this->raw($variable);

        if ($raw === null) {
            return $default;
        }

        if (is_bool($raw)) {
            return $raw;
        }

        $value = filter_var($raw, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);

        if ($value === null) {
            $this->note($variable, $default ? 'true' : 'false', 'true ou false');

            return $default;
        }

        return $value;
    }

    /**
     * @return list<array{variable: string, used: string, expected: string}>
     */
    public function ignored(): array
    {
        return $this->ignored;
    }

    /**
     * L'entier lu ; null si la variable est absente ou vide ; false si elle est mal écrite ou hors bornes.
     */
    private function readInteger(string $variable, int $min, int $max): int|false|null
    {
        $raw = $this->raw($variable);

        if ($raw === null) {
            return null;
        }

        if (! is_string($raw) || preg_match('/^[+-]?\d+$/', $raw) !== 1) {
            return false;
        }

        $value = (int) $raw;

        return $value >= $min && $value <= $max ? $value : false;
    }

    /**
     * La valeur sans espaces autour ; null si absente ou vide. env() rend déjà un booléen pour « true » ou « false ».
     */
    private function raw(string $variable): string|bool|null
    {
        $value = ($this->source)($variable);

        if ($value === null || is_bool($value)) {
            return $value;
        }

        $value = trim(is_scalar($value) ? (string) $value : '');

        return $value === '' ? null : $value;
    }

    private function note(string $variable, string $used, string $expected): void
    {
        $this->ignored[] = ['variable' => $variable, 'used' => $used, 'expected' => $expected];
    }

    private function number(float $value): string
    {
        return rtrim(rtrim(number_format($value, 2, '.', ''), '0'), '.');
    }
}
