<?php

namespace App\Console\Commands;

use App\Enums\ActivityAction;
use App\Enums\UserRole;
use App\Models\User;
use App\Services\ActivityLogger;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Donne le rôle administrateur à un compte existant (premier administrateur en
 * production : docs/deploy.md). Le compte doit être actif et son email validé : les
 * pages d'administration exigent les deux. Le rôle n'est jamais modifiable depuis le
 * navigateur (hors #[Fillable]) ; la promotion est inscrite au journal, sans auteur.
 */
#[Signature('memo:make-admin {email : Adresse email du compte à promouvoir}')]
#[Description('Donne le rôle administrateur à un compte existant')]
class MakeAdmin extends Command
{
    public function handle(ActivityLogger $activityLogger): int
    {
        $email = mb_strtolower(trim((string) $this->argument('email')));
        $user = User::query()->where('email', $email)->first();

        if ($user === null) {
            $this->error("Aucun compte n’utilise l’adresse {$email}.");

            return self::FAILURE;
        }

        if (! $user->is_active) {
            $this->error('Ce compte est désactivé : réactivez-le avant de lui donner le rôle administrateur.');

            return self::FAILURE;
        }

        if (! $user->hasVerifiedEmail()) {
            $this->error('Ce compte n’a pas encore validé son adresse email : il ne pourrait pas ouvrir l’administration.');

            return self::FAILURE;
        }

        if ($user->role === UserRole::Admin) {
            $this->info("{$user->email} est déjà administrateur.");

            return self::SUCCESS;
        }

        $user->forceFill(['role' => UserRole::Admin])->save();
        $activityLogger->record(ActivityAction::AdminUserPromoted, null, $user);

        $this->info("{$user->email} est maintenant administrateur.");

        return self::SUCCESS;
    }
}
