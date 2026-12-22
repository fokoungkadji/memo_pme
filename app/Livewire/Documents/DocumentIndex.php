<?php

namespace App\Livewire\Documents;

use App\Models\Document;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\On;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Liste des documents de l'utilisateur connecté, et de lui seul : la requête
 * part de sa relation `documents()` (une Policy ne filtre pas une liste).
 */
#[Layout('components.layouts.app')]
#[Title('Mes documents')]
class DocumentIndex extends Component
{
    use WithPagination;

    public const SORT_NEWEST = 'recent';

    public const SORT_OLDEST = 'oldest';

    private const SEARCH_MAX_LENGTH = 255;

    #[Url(as: 'q', except: '')]
    public string $search = '';

    #[Url(as: 'tri', except: self::SORT_NEWEST)]
    public string $sort = self::SORT_NEWEST;

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedSort(): void
    {
        $this->resetPage();
    }

    /**
     * Un document vient d'être déposé : retour à la première page, où il apparaît.
     */
    #[On('document-uploaded')]
    public function showLatestDocuments(): void
    {
        $this->resetPage();
    }

    public function render(): View
    {
        /** @var User $user */
        $user = Auth::user();
        $search = $this->normalizedSearch();

        $perPage = (int) config('documents.per_page');
        $documents = $this->filteredDocuments($user, $search)->paginate($perPage);

        // Page au-delà de la dernière (vieux lien, document supprimé ailleurs) : on affiche la dernière.
        if ($documents->isEmpty() && $documents->currentPage() > 1) {
            $this->setPage(max(1, $documents->lastPage()));
            $documents = $this->filteredDocuments($user, $search)->paginate($perPage);
        }

        return view('livewire.documents.document-index', [
            'documents' => $documents,
            // La liste se rafraîchit toute seule tant qu'un document affiché est en cours de lecture.
            'hasExtractionInProgress' => $documents->contains(fn (Document $document): bool => $document->extraction_status->isInProgress()),
            'isSearching' => $search !== '',
            // Sans recherche, le total suffit ; avec une recherche vide de résultat, il faut savoir
            // s'il existe d'autres documents (« aucun résultat » plutôt que « aucun document »).
            'hasAnyDocument' => $search === '' ? $documents->total() > 0 : $user->documents()->exists(),
        ]);
    }

    /**
     * @return HasMany<Document, User>
     */
    private function filteredDocuments(User $user, string $search): HasMany
    {
        $direction = $this->sort === self::SORT_OLDEST ? 'asc' : 'desc';

        return $user->documents()
            ->select(['id', 'user_id', 'title', 'original_name', 'type', 'extraction_status', 'created_at'])
            ->when($search !== '', fn ($query) => $query->where('title', 'like', '%'.$this->escapeLike($search).'%'))
            ->orderBy('created_at', $direction)
            ->orderBy('id', $direction);
    }

    private function normalizedSearch(): string
    {
        return mb_substr(trim($this->search), 0, self::SEARCH_MAX_LENGTH);
    }

    /**
     * `%` et `_` cherchés tels quels, pas comme jokers SQL.
     */
    private function escapeLike(string $value): string
    {
        return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $value);
    }
}
