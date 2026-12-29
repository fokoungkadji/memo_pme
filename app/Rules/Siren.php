<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Numéro SIREN : 9 chiffres dont le dernier est une clé de contrôle (formule de Luhn).
 * Vérification locale seulement : un numéro valide n'est pas forcément attribué.
 */
class Siren implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || preg_match('/^\d{9}$/', $value) !== 1) {
            $fail('credits.billing_address.siren_format')->translate();

            return;
        }

        if (! self::hasValidKey($value)) {
            $fail('credits.billing_address.siren_key')->translate();
        }
    }

    /**
     * Luhn : en partant de la droite, un chiffre sur deux est doublé (et réduit de 9 s'il
     * dépasse 9) ; la somme doit être un multiple de 10. Neuf zéros passent ce calcul mais
     * ne désignent aucune entreprise.
     */
    public static function hasValidKey(string $digits): bool
    {
        if ((int) $digits === 0) {
            return false;
        }

        $sum = 0;

        foreach (str_split(strrev($digits)) as $position => $digit) {
            $value = (int) $digit * ($position % 2 === 1 ? 2 : 1);
            $sum += $value > 9 ? $value - 9 : $value;
        }

        return $sum % 10 === 0;
    }
}
