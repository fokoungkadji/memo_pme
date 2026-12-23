<?php

namespace Tests\Feature\Auth;

/**
 * Longueur d'un nouveau mot de passe (inscription, réinitialisation, profil) : bcrypt ne lit que
 * les 72 premiers octets, donc un mot de passe plus long serait tronqué en silence. Limites :
 * 64 caractères ET 72 octets (une lettre accentuée occupe 2 octets, un emoji 4).
 */
trait PasswordLengthCases
{
    private const string TOO_MANY_CHARACTERS = 'Le mot de passe ne doit pas dépasser 64 caractères.';

    private const string TOO_MANY_BYTES = 'Le mot de passe est trop long : les lettres accentuées et les emojis comptent pour plusieurs caractères. Raccourcissez-le.';

    /**
     * [mot de passe, message d'erreur attendu ou null s'il est accepté].
     *
     * @return array<string, array{string, ?string}>
     */
    public static function passwordLengths(): array
    {
        return [
            '64 caractères simples (limite)' => [str_repeat('Aa1', 21).'B', null],
            '65 caractères simples' => [str_repeat('Aa1', 21).'Bc', self::TOO_MANY_CHARACTERS],
            '255 caractères simples' => [str_repeat('Aa1', 85), self::TOO_MANY_CHARACTERS],
            'accents : 71 octets' => ['Aa1'.str_repeat('é', 34), null],
            'accents : 73 octets pour 38 caractères' => ['Aa1'.str_repeat('é', 35), self::TOO_MANY_BYTES],
            'emojis : 72 octets (limite)' => ['Aa1bcdefghij'.str_repeat('😀', 15), null],
            'emojis : 76 octets pour 28 caractères' => ['Aa1bcdefghij'.str_repeat('😀', 16), self::TOO_MANY_BYTES],
        ];
    }

    /**
     * @param  array<int, string>  $errors
     */
    private function assertPasswordLengthOutcome(?string $expectedError, array $errors): void
    {
        if ($expectedError === null) {
            $this->assertSame([], $errors, 'Mot de passe refusé à tort.');

            return;
        }

        $this->assertSame([$expectedError], $errors);
    }
}
