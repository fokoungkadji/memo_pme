<?php

namespace App\Livewire\Admin;

use App\Enums\PaymentStatus;
use App\Enums\PurchaseType;
use App\Livewire\Concerns\AuthorizesAdmin;
use App\Livewire\Concerns\KeepsTextQueryParameters;
use App\Models\Purchase;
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
 * Liste de tous les achats (paiement simulé), de tous les comptes : recherche par
 * libellé ou par acheteur (nom, email), filtres (statut, type, compte). Une valeur de
 * filtre inconnue est ignorée. Aucune donnée de paiement n'est affichée : il n'y en a pas.
 */
#[Layout('components.layouts.app')]
#[Title('Tous les achats')]
class PurchaseIndex extends Component
{
    use AuthorizesAdmin;
    use KeepsTextQueryParameters;
    use WithPagination;

    public const PER_PAGE = 20;

    private const SEARCH_MAX_LENGTH = 255;

    private const ID_MAX_DIGITS = 18;

    #[Url(as: 'q', except: '')]
    public string $search = '';

    #[Url(as: 'statut', except: '')]
    public string $status = '';

    #[Url(as: 'type', except: '')]
    public string $type = '';

    #[Url(as: 'compte', except: '')]
    public string $account = '';

    public function mount(): void
    {
        $this->keepTextQueryParameters(['search' => 'q']);
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['search', 'status', 'type', 'account'], true)) {
            $this->resetPage();
        }
    }

    public function clearAccount(): void
    {
        $this->reset('account');
        $this->resetPage();
    }

    public function render(): View
    {
        $purchases = $this->filteredPurchases()->paginate(self::PER_PAGE);

        if ($purchases->isEmpty() && $purchases->currentPage() > 1) {
            $this->setPage(max(1, $purchases->lastPage()));
            $purchases = $this->filteredPurchases()->paginate(self::PER_PAGE);
        }

        return view('livewire.admin.purchase-index', [
            'purchases' => $purchases,
            'accountId' => $this->accountId(),
            'accountFilter' => $this->accountId() === null ? null : User::query()->select(['id', 'name'])->find($this->accountId()),
            'isFiltering' => $this->normalizedSearch() !== '' || $this->status !== '' || $this->type !== '' || $this->accountId() !== null,
        ]);
    }

    /**
     * @return Builder<Purchase>
     */
    private function filteredPurchases(): Builder
    {
        $search = $this->normalizedSearch();

        return Purchase::query()
            ->select(['id', 'user_id', 'type', 'label', 'credits', 'amount_cents', 'currency', 'status', 'paid_at', 'created_at'])
            ->with(['user:id,name,email', 'invoice:id,purchase_id,number,pdf_path'])
            ->when($search !== '', function (Builder $query) use ($search): void {
                $pattern = LikePattern::contains($search);
                $query->where(fn (Builder $query) => $query
                    ->where('label', 'like', $pattern)
                    ->orWhereHas('user', fn (Builder $buyer) => $buyer->where('name', 'like', $pattern)->orWhere('email', 'like', $pattern)));
            })
            ->when(PaymentStatus::tryFrom($this->status), fn (Builder $query, PaymentStatus $status) => $query->where('status', $status->value))
            ->when(PurchaseType::tryFrom($this->type), fn (Builder $query, PurchaseType $type) => $query->where('type', $type->value))
            ->when($this->accountId(), fn (Builder $query, int $accountId) => $query->where('user_id', $accountId))
            ->latest('created_at')
            ->latest('id');
    }

    private function accountId(): ?int
    {
        $account = trim($this->account);

        return preg_match('/^[1-9][0-9]{0,'.(self::ID_MAX_DIGITS - 1).'}$/', $account) === 1 ? (int) $account : null;
    }

    private function normalizedSearch(): string
    {
        return mb_substr(trim($this->search), 0, self::SEARCH_MAX_LENGTH);
    }
}
