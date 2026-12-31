<?php

namespace App\Livewire\Concerns;

use App\Models\User;
use App\Support\Duration;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

/** Redemande le mot de passe actuel avant une action sensible, avec une limite d'essais par compte. */
trait ConfirmsCurrentPassword
{
    private const PASSWORD_MAX_ATTEMPTS = 5;

    private const PASSWORD_DECAY_SECONDS = 60;

    /**
     * Vérifie le mot de passe de l'utilisateur connecté, avec limitation des
     * tentatives par utilisateur (et non par IP, qu'un attaquant peut changer). Ajoute l'erreur sur le champ et renvoie false s'il est faux.
     *
     * @throws ValidationException quand il y a trop d'essais
     */
    protected function currentPasswordIsConfirmed(string $field, string $password, string $scope): bool
    {
        /** @var User $user */
        $user = Auth::user();
        $key = $scope.'|'.$user->getAuthIdentifier();

        if (RateLimiter::tooManyAttempts($key, self::PASSWORD_MAX_ATTEMPTS)) {
            throw ValidationException::withMessages([
                $field => __('auth.password_throttle', ['delay' => Duration::format(RateLimiter::availableIn($key))]),
            ]);
        }

        if (! Hash::check($password, $user->getAuthPassword())) {
            RateLimiter::hit($key, self::PASSWORD_DECAY_SECONDS);
            $this->addError($field, __('auth.password'));

            return false;
        }

        RateLimiter::clear($key);

        return true;
    }
}
