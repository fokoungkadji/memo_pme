<?php

namespace App\Livewire\Documents;

use App\Livewire\Concerns\StaysWithinLastPage;
use App\Models\Document;
use App\Models\User;
use App\Services\Rag\DocumentProgressResolver;
use App\Support\DocumentProgress;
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
    use StaysWithinLastPage;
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

        $documents = $this->withinLastPage($documents, fn () => $this->filteredDocuments($user, $search)->paginate($perPage));

        $resolver = app(DocumentProgressResolver::class);
        /** @var array<int, DocumentProgress> $progresses */
        $progresses = $documents->getCollection()
            ->mapWithKeys(fn (Document $document): array => [$document->id => $resolver->for($document)])
            ->all();

        return view('livewire.documents.document-index', [
            'documents' => $documents,
            'progresses' => $progresses,
            // La liste se rafraîchit toute seule tant qu'un document AFFICHÉ est en cours de traitement
            // (lecture ou indexation) ; sans document en cours sur la page, plus de requête.
            'hasProcessing' => collect($progresses)->contains(fn (DocumentProgress $progress): bool => $progress->isInProgress()),
            'isSearching' => $search !== '',
            // Sans recherche, le total suffit ; avec une recherche vide de résultat, il faut savoir
            // s'il existe d'autres documents (« aucun résultat » plutôt que « aucun document »).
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
            ->select([
                'id', 'user_id', 'title', 'original_name', 'type', 'created_at',
                'extraction_status', 'extracted_at',
                'indexing_status', 'indexing_processed', 'indexing_total', 'indexing_run', 'indexed_at', 'updated_at',
            ])
            ->when($search !== '', fn ($query) => $query->whereTitleContains($search))
            ->orderBy('created_at', $direction)
            ->orderBy('id', $direction);
    }

    private function normalizedSearch(): string
    {
        return mb_substr(trim($this->search), 0, self::SEARCH_MAX_LENGTH);
    }
}
