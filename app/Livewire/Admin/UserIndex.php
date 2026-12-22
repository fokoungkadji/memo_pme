<?php

namespace App\Livewire\Admin;

use App\Enums\UserRole;
use App\Livewire\Concerns\AuthorizesAdmin;
use App\Livewire\Concerns\KeepsTextQueryParameters;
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
 * Liste de tous les comptes : recherche (nom, email), filtres (rôle, statut, email
 * validé) et tri. Les valeurs venues du navigateur (URL, champs) ne sont utilisées
 * que si elles figurent dans les listes autorisées ci-dessous ; sinon elles sont ignorées.
 */
#[Layout('components.layouts.app')]
#[Title('Utilisateurs')]
class UserIndex extends Component
{
    use AuthorizesAdmin;
    use KeepsTextQueryParameters;
    use WithPagination;

    public const PER_PAGE = 20;

    public const DEFAULT_SORT = 'recent';

    /**
     * Tris proposés : valeur de l'URL => [colonne, sens].
     *
     * @var array<string, array{string, string}>
     */
    public const SORTS = [
        'recent' => ['created_at', 'desc'],
        'oldest' => ['created_at', 'asc'],
        'name' => ['name', 'asc'],
        'email' => ['email', 'asc'],
        'documents' => ['documents_count', 'desc'],
    ];

    private const SEARCH_MAX_LENGTH = 255;

    #[Url(as: 'q', except: '')]
    public string $search = '';

    #[Url(except: '')]
    public string $role = '';

    #[Url(as: 'statut', except: '')]
    public string $status = '';

    #[Url(as: 'email', except: '')]
    public string $verification = '';

    #[Url(as: 'tri', except: self::DEFAULT_SORT)]
    public string $sort = self::DEFAULT_SORT;

    public function mount(): void
    {
        $this->keepTextQueryParameters(['search' => 'q']);
    }

    /**
     * Revient à la première page dès qu'un filtre ou le tri change.
     */
    public function updated(string $property): void
    {
        if (in_array($property, ['search', 'role', 'status', 'verification', 'sort'], true)) {
            $this->resetPage();
        }
    }

    public function render(): View
    {
        $users = $this->filteredUsers()->paginate(self::PER_PAGE);

        if ($users->isEmpty() && $users->currentPage() > 1) {
            $this->setPage(max(1, $users->lastPage()));
            $users = $this->filteredUsers()->paginate(self::PER_PAGE);
        }

        return view('livewire.admin.user-index', [
            'users' => $users,
            'isFiltering' => $this->normalizedSearch() !== '' || $this->role !== '' || $this->status !== '' || $this->verification !== '',
        ]);
    }

    /**
     * @return Builder<User>
     */
    private function filteredUsers(): Builder
    {
        $search = $this->normalizedSearch();
        [$column, $direction] = self::SORTS[$this->sort] ?? self::SORTS[self::DEFAULT_SORT];

        return User::query()
            ->select(['id', 'name', 'email', 'email_verified_at', 'role', 'is_active', 'created_at'])
            ->withCount('documents')
            ->when($search !== '', function (Builder $query) use ($search): void {
                $pattern = LikePattern::contains($search);
                $query->where(fn (Builder $query) => $query->where('name', 'like', $pattern)->orWhere('email', 'like', $pattern));
            })
            ->when(UserRole::tryFrom($this->role), fn (Builder $query, UserRole $role) => $query->where('role', $role->value))
            ->when($this->status === 'active', fn (Builder $query) => $query->where('is_active', true))
            ->when($this->status === 'inactive', fn (Builder $query) => $query->where('is_active', false))
            ->when($this->verification === 'verified', fn (Builder $query) => $query->whereNotNull('email_verified_at'))
            ->when($this->verification === 'unverified', fn (Builder $query) => $query->whereNull('email_verified_at'))
            ->orderBy($column, $direction)
            ->orderBy('id', $direction);
    }

    private function normalizedSearch(): string
    {
        return mb_substr(trim($this->search), 0, self::SEARCH_MAX_LENGTH);
    }
}
