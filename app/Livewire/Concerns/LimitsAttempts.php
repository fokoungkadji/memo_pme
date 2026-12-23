<?php

namespace App\Livewire\Concerns;

use App\Support\Duration;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

/**
 * Limites de demandes par clé (IP, email, utilisateur…), avec le même message
 * quel que soit le compte visé : la limite ne doit rien révéler.
 */
trait LimitsAttempts
{
    /**
     * Refuse la demande si une des limites est atteinte.
     *
     * @param  list<array{key: string, max: int, decay: int}>  $limits
     */
    protected function throwIfTooManyAttempts(array $limits, string $field): void
    {
        $blocked = $this->blockedLimit($limits);

        if ($blocked !== null) {
            throw ValidationException::withMessages([
                $field => __('auth.too_many_requests', [
                    'delay' => Duration::format(RateLimiter::availableIn($blocked['key'])),
                ]),
            ]);
        }
    }

    /**
     * Première limite atteinte, ou null.
     *
     * @param  list<array{key: string, max: int, decay: int}>  $limits
     * @return array{key: string, max: int, decay: int}|null
     */
    protected function blockedLimit(array $limits): ?array
    {
        foreach ($limits as $limit) {
            if (RateLimiter::tooManyAttempts($limit['key'], $limit['max'])) {
                return $limit;
            }
        }

        return null;
    }

    /**
     * Compte une tentative sur chaque limite.
     *
     * @param  list<array{key: string, max: int, decay: int}>  $limits
     */
    protected function hitLimits(array $limits): void
    {
        foreach ($limits as $limit) {
            RateLimiter::hit($limit['key'], $limit['decay']);
        }
    }
}
