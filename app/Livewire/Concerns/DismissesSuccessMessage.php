<?php

namespace App\Livewire\Concerns;

use Livewire\Attributes\On;

/**
 * Message de succès d'un formulaire du profil, qui disparaît dès que l'utilisateur
 * lance une autre action sur la page (dans ce formulaire ou dans un autre).
 *
 * Chaque action annonce son début par l'événement `profile-action-started`, qui
 * porte l'identifiant du composant émetteur : les autres composants effacent leur
 * message, l'émetteur garde le sien (il vient de le poser).
 */
trait DismissesSuccessMessage
{
    public bool $saved = false;

    protected function beginAction(): void
    {
        $this->clearFeedback();
        $this->dispatch('profile-action-started', source: $this->getId());
    }

    #[On('profile-action-started')]
    public function dismissSuccessMessage(string $source): void
    {
        if ($source !== $this->getId()) {
            $this->clearFeedback();
        }
    }

    /**
     * Efface le retour visuel du formulaire ; un composant qui affiche autre chose
     * que le message de succès redéfinit cette méthode.
     */
    protected function clearFeedback(): void
    {
        $this->saved = false;
    }
}
