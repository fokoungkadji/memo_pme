<?php

namespace App\Policies;

use App\Models\Document;
use App\Models\User;

/**
 * Droits sur les documents : chaque utilisateur ne voit et ne modifie que ses
 * propres documents. L'administrateur actif peut les consulter et les supprimer
 * (cahier des charges, section 14), mais pas les modifier.
 *
 * La Policy contrôle un document précis. Les listes doivent en plus partir de la
 * relation (`$user->documents()`) : une Policy ne filtre pas une requête.
 */
class DocumentPolicy
{
    /**
     * Un compte désactivé n'a aucun droit, même sur ses propres documents
     * (défense en profondeur : le middleware `active` le déconnecte déjà côté web,
     * mais l'API par jeton ne passera pas forcément par lui).
     */
    public function before(User $user): ?bool
    {
        return $user->is_active ? null : false;
    }

    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, Document $document): bool
    {
        return $this->owns($user, $document) || $user->isActiveAdmin();
    }

    public function create(User $user): bool
    {
        return $user->hasVerifiedEmail();
    }

    public function update(User $user, Document $document): bool
    {
        return $this->owns($user, $document);
    }

    public function delete(User $user, Document $document): bool
    {
        return $this->owns($user, $document) || $user->isActiveAdmin();
    }

    private function owns(User $user, Document $document): bool
    {
        return $document->user_id === $user->id;
    }
}
