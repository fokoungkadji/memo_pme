<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Numéro de TVA intracommunautaire français : « FR », une clé de 2 chiffres, puis le SIREN.
 * La clé vaut (12 + 3 × (SIREN mod 97)) mod 97. Les clés contenant des lettres, rares, ne
 * sont pas reconnues. Si un SIREN est saisi à côté, les deux doivent désigner le même.
 */
class FrenchVatNumber implements ValidationRule
{
    public function __construct(private ?string $siren = null) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || preg_match('/^FR(\d{2})(\d{9})$/', $value, $parts) !== 1) {
            $fail('credits.billing_address.vat_format')->translate();

            return;
        }

        [, $key, $siren] = $parts;

        if (! Siren::hasValidKey($siren) || (int) $key !== self::keyFor($siren)) {
            $fail('credits.billing_address.vat_key')->translate();

            return;
        }

        if ($this->siren !== null && $this->siren !== '' && $this->siren !== $siren) {
            $fail('credits.billing_address.vat_siren_mismatch')->translate();
        }
    }

    public static function keyFor(string $siren): int
    {
        return (12 + 3 * ((int) $siren % 97)) % 97;
    }
}
