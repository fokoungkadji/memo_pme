<?php

namespace App\Rules;

use App\Livewire\Auth\Register;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Translation\PotentiallyTranslatedString;

/**
 * bcrypt ne lit que les 72 premiers octets d'un mot de passe : au-delà, il le tronque en silence.
 * Une lettre accentuée occupe 2 octets et un emoji 4 : un mot de passe de moins de 64 caractères
 * peut donc dépasser la limite. Un mot de passe trop long en caractères est déjà refusé par `max`,
 * qui donne le message le plus simple : cette règle ne s'en mêle pas.
 */
class FitsBcryptLimit implements ValidationRule
{
    public const MAX_BYTES = 72;

    /**
     * @param  Closure(string, ?string=): PotentiallyTranslatedString  $fail
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || mb_strlen($value) > Register::MAX_LENGTH) {
            return;
        }

        if (strlen($value) > self::MAX_BYTES) {
            $fail('validation.custom.password.bytes')->translate();
        }
    }
}
