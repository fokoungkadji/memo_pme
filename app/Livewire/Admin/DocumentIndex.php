<?php

namespace App\Livewire\Admin;

use App\Enums\DocumentType;
use App\Enums\ExtractionStatus;
use App\Enums\IndexingStatus;
use App\Livewire\Concerns\AuthorizesAdmin;
use App\Livewire\Concerns\KeepsTextQueryParameters;
use App\Livewire\Concerns\StaysWithinLastPage;
use App\Models\Document;
use App\Models\User;
use App\Support\LikePattern;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Liste de tous les documents, de tous les comptes : recherche par titre ou par
 * propriétaire (nom, email), filtres (format, état de l'extraction, état de l'indexation, propriétaire).
 * Une valeur de filtre inconnue est ignorée. Le texte extrait n'est jamais chargé.
 */
#[Layout('components.layouts.app')]
#[Title('Tous les documents')]
class DocumentIndex extends Component
{
    use AuthorizesAdmin;
    use KeepsTextQueryParameters;
    use StaysWithinLastPage;
    use WithPagination;

    public const PER_PAGE = 20;

    private const SEARCH_MAX_LENGTH = 255;

    private const ID_MAX_DIGITS = 18;

    #[Url(as: 'q', except: '')]
    public string $search = '';

    #[Url(as: 'format', except: '')]
    public string $type = '';

    #[Url(as: 'statut', except: '')]
    public string $status = '';

    #[Url(as: 'indexation', except: '')]
    public string $indexing = '';

    #[Url(as: 'proprietaire', except: '')]
    public string $owner = '';

    public function mount(): void
    {
        $this->keepTextQueryParameters(['search' => 'q']);
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['search', 'type', 'status', 'indexing', 'owner'], true)) {
            $this->resetPage();
        }
    }

    public function clearOwner(): void
    {
        $this->reset('owner');
        $this->resetPage();
    }

    public function render(): View
    {
        $documents = $this->filteredDocuments()->paginate(self::PER_PAGE);

        $documents = $this->withinLastPage($documents, fn () => $this->filteredDocuments()->paginate(self::PER_PAGE));

        return view('livewire.admin.document-index', [
            'documents' => $documents,
            'ownerId' => $this->ownerId(),
            'ownerFilter' => $this->ownerId() === null ? null : User::query()->select(['id', 'name'])->find($this->ownerId()),
            'isFiltering' => $this->normalizedSearch() !== '' || $this->type !== '' || $this->status !== '' || $this->indexing !== '' || $this->ownerId() !== null,
        ]);
    }

    /**
     * @return Builder<Document>
     */
    private function filteredDocuments(): Builder
    {
        $search = $this->normalizedSearch();

        return Document::query()
            ->select(['id', 'user_id', 'title', 'original_name', 'type', 'size_bytes', 'extraction_status', 'indexing_status', 'created_at'])
            ->withCount('chunks')
            ->with('user:id,name,email')
            ->when($search !== '', function (Builder $query) use ($search): void {
                $pattern = LikePattern::contains($search);
                $query->where(fn (Builder $query) => $query
                    ->where('title', 'like', $pattern)
                    ->orWhereHas('user', fn (Builder $owner) => $owner->where('name', 'like', $pattern)->orWhere('email', 'like', $pattern)));
            })
            ->when(DocumentType::tryFrom($this->type), fn (Builder $query, DocumentType $type) => $query->where('type', $type->value))
            ->when(ExtractionStatus::tryFrom($this->status), fn (Builder $query, ExtractionStatus $status) => $query->where('extraction_status', $status->value))
            ->when(IndexingStatus::tryFrom($this->indexing), fn (Builder $query, IndexingStatus $status) => $query->where('indexing_status', $status->value))
            ->when($this->ownerId(), fn (Builder $query, int $ownerId) => $query->where('user_id', $ownerId))
            ->latest('created_at')
            ->latest('id');
    }

    /**
     * Identifiant du propriétaire filtré (lien de la fiche d'un compte), ou null si la valeur n'est pas un identifiant.
     */
    private function ownerId(): ?int
    {
        $owner = trim($this->owner);

        return preg_match('/^[1-9][0-9]{0,'.(self::ID_MAX_DIGITS - 1).'}$/', $owner) === 1 ? (int) $owner : null;
    }

    private function normalizedSearch(): string
    {
        return mb_substr(trim($this->search), 0, self::SEARCH_MAX_LENGTH);
    }
}
