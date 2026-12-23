<?php

namespace App\Enums;

/**
 * Droits qu'un jeton personnel de l'API peut recevoir (colonne `abilities` de Sanctum).
 *
 * Liste fermée : un jeton ne reçoit jamais `*` ni un droit inconnu.
 */
enum ApiAbility: string
{
    case DocumentsRead = 'documents:read';
    case DocumentsWrite = 'documents:write';
    case AiRead = 'ai:read';

    public function label(): string
    {
        return __('api.abilities.'.$this->name);
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(fn (self $ability): string => $ability->value, self::cases());
    }
}
