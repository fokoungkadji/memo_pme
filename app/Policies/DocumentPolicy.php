<?php

namespace App\Policies;

use App\Models\Document;
use App\Models\User;

/**
 * Droits sur les documents : chaque utilisateur ne voit et ne modifie que ses
 * propres documents. L'administrateur actif peut les consulter et les supprimer
 * (cahier des charges, section 14), mais pas les modifier. L'espace d'administration a
 * ses propres pages, protégées par `can:access-admin` (docs/security.md § 6).
 *
 * La Policy contrôle un document précis. Les pages `/documents` chargent en plus
 * chaque document par la relation (`$user->documents()->findOrFail()`) : le document
 * d'un autre donne une 404, comme un document inexistant, et même un administrateur
 * n'y accède pas par ces pages. Une Policy ne filtre pas non plus une liste.
 */
class DocumentPolicy
{
    /**
     * Un compte désactivé n'a aucun droit, même sur ses propres documents
     * (défense en profondeur : le middleware `active` le déconnecte déjà côté web,
     * et `api.account` le refuse sur l'API par jeton).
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

    /**
     * Relancer l'indexation d'un document depuis l'espace d'administration (documents en échec
     * ou jamais indexés). Le propriétaire a son propre bouton « Réessayer l'indexation ».
     */
    public function reindex(User $user, Document $document): bool
    {
        return $user->isActiveAdmin();
    }

    private function owns(User $user, Document $document): bool
    {
        return $document->user_id === $user->id;
    }
}
