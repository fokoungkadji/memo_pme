<?php

namespace App\Services;

use App\Enums\ActivityAction;
use App\Exceptions\LastAdminException;
use App\Models\User;
use App\Support\AccountSessions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Désactivation et réactivation d'un compte par un administrateur.
 *
 * Les droits (UserPolicy : administrateur actif, jamais sur son propre compte) sont
 * contrôlés avant l'appel. Rien n'est journalisé si le compte était déjà dans l'état
 * demandé (double clic, deux administrateurs en même temps).
 */
class AccountStatusService
{
    private const REMEMBER_TOKEN_LENGTH = 60;

    private const TRANSACTION_ATTEMPTS = 3;

    public function __construct(
        private ActivityLogger $activityLogger,
        private AccountSessions $sessions,
    ) {}

    /**
     * Désactive le compte et le déconnecte partout : sessions en base, jetons de l'API
     * et jeton « se souvenir de moi » (changé, donc le cookie ne reconnecte plus).
     *
     * @return bool false si le compte était déjà désactivé
     *
     * @throws LastAdminException
     */
    public function deactivate(User $account, User $admin): bool
    {
        $changed = $this->changeStatus($account, false, [
            'remember_token' => Str::random(self::REMEMBER_TOKEN_LENGTH),
        ]);

        if ($changed) {
            $this->sessions->endAll($account);
            $this->activityLogger->record(ActivityAction::AdminUserDeactivated, $admin, $account);
        }

        return $changed;
    }

    /**
     * @return bool false si le compte était déjà actif
     */
    public function reactivate(User $account, User $admin): bool
    {
        $changed = $this->changeStatus($account, true);

        if ($changed) {
            $this->activityLogger->record(ActivityAction::AdminUserReactivated, $admin, $account);
        }

        return $changed;
    }

    /**
     * Le compte est relu verrouillé dans la transaction : la garde du dernier
     * administrateur (User::booted) et l'état « déjà fait » portent sur l'état réel.
     *
     * @param  array<string, mixed>  $extraAttributes
     */
    private function changeStatus(User $account, bool $isActive, array $extraAttributes = []): bool
    {
        return DB::transaction(function () use ($account, $isActive, $extraAttributes): bool {
            $current = User::query()->lockForUpdate()->findOrFail($account->getKey());

            if ($current->is_active === $isActive) {
                return false;
            }

            $current->forceFill(['is_active' => $isActive, ...$extraAttributes])->save();
            $account->setRawAttributes($current->getAttributes(), true);

            return true;
        }, self::TRANSACTION_ATTEMPTS);
    }
}
