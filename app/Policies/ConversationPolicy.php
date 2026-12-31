<?php

namespace App\Policies;

use App\Models\Conversation;
use App\Models\User;

/**
 * Droits sur les conversations de l'assistant (docs/security.md § 15) : seul le propriétaire voit, continue
 * ou supprime une conversation. Aucun droit pour l'administrateur : ce que les gens demandent à
 * leurs documents reste privé (contrairement aux documents, qu'il peut consulter pour la modération).
 *
 * Comme pour les documents, le chargement passe aussi par la relation
 * (`$user->conversations()->findOrFail()`) : la conversation d'un autre donne une 404, comme une
 * conversation inexistante, sans révéler qu'elle existe.
 */
class ConversationPolicy
{
    /**
     * Un compte désactivé n'a aucun droit, même sur ses propres conversations (l'API par jeton ne
     * passe pas forcément par le middleware `active`).
     */
    public function before(User $user): ?bool
    {
        return $user->is_active ? null : false;
    }

    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, Conversation $conversation): bool
    {
        return $this->owns($user, $conversation);
    }

    /**
     * Continuer la conversation (poser une nouvelle question dedans).
     */
    public function update(User $user, Conversation $conversation): bool
    {
        return $this->owns($user, $conversation);
    }

    public function delete(User $user, Conversation $conversation): bool
    {
        return $this->owns($user, $conversation);
    }

    private function owns(User $user, Conversation $conversation): bool
    {
        return $conversation->user_id === $user->id;
    }
}
