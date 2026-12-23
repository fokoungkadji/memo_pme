<?php

namespace App\Enums;

use Illuminate\Support\Carbon;

/**
 * Durées de validité proposées à la création d'un jeton personnel.
 */
enum ApiTokenLifetime: string
{
    case ThirtyDays = '30';
    case NinetyDays = '90';
    case Never = 'never';

    public function expiresAt(): ?Carbon
    {
        return match ($this) {
            self::ThirtyDays => now()->addDays(30),
            self::NinetyDays => now()->addDays(90),
            self::Never => null,
        };
    }

    public function label(): string
    {
        return __('api.lifetimes.'.$this->name);
    }
}
