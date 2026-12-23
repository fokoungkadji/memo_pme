<?php

namespace App\Livewire\Concerns;

use Closure;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Livewire\Livewire;

/**
 * Liste paginée (WithPagination) ouverte au-delà de sa dernière page (`?page=999`, lien ancien,
 * élément supprimé) : la dernière page réelle est affichée et l'adresse est corrigée.
 * À l'ouverture de la page, redirection vers la bonne adresse (les autres paramètres sont
 * gardés, le message flash aussi) ; pendant une action Livewire, `setPage()` met l'adresse à jour.
 */
trait StaysWithinLastPage
{
    /**
     * @template TPaginator of LengthAwarePaginator<int, mixed>
     *
     * @param  TPaginator  $items
     * @param  Closure(): TPaginator  $paginate  relance la requête sur la page corrigée
     * @return TPaginator
     */
    protected function withinLastPage(LengthAwarePaginator $items, Closure $paginate): LengthAwarePaginator
    {
        if (! $items->isEmpty() || $items->currentPage() <= 1) {
            return $items;
        }

        $lastPage = max(1, $items->lastPage());
        $this->setPage($lastPage);

        if (! Livewire::isLivewireRequest()) {
            session()->reflash();
            $this->redirect($lastPage > 1 ? request()->fullUrlWithQuery(['page' => $lastPage]) : request()->fullUrlWithoutQuery(['page']));
        }

        return $paginate();
    }
}
