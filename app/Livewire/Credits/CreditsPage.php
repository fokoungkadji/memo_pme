<?php

namespace App\Livewire\Credits;

use App\Exceptions\InvalidOfferException;
use App\Exceptions\SubscriptionAlreadyActiveException;
use App\Livewire\Concerns\LimitsAttempts;
use App\Models\Purchase;
use App\Models\Subscription;
use App\Models\User;
use App\Services\CreditService;
use App\Services\OfferCatalog;
use App\Services\PurchaseService;
use App\Services\SubscriptionService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Page Crédits : soldes par source, offres, abonnement (souscrire, résilier) et
 * historique des achats. Rien n'y vient du navigateur sauf l'identifiant d'une offre,
 * retrouvé dans `config/billing.php` : le montant et le nombre de crédits sont ceux du serveur.
 */
#[Layout('components.layouts.app')]
#[Title('Crédits et achats')]
class CreditsPage extends Component
{
    use LimitsAttempts;
    use WithPagination;

    private const ACTION_DECAY_SECONDS = 60;

    /** Clés de session des messages de la page, et type d'alerte de chacune. */
    private const FLASH_TYPES = ['status' => 'success', 'warning' => 'warning', 'info' => 'info'];

    /**
     * Messages reçus à l'ouverture de la page (paiement accepté, refusé…). Copiés de la
     * session dans `mount()` : le rafraîchissement automatique (wire:poll, facture en
     * préparation) est une nouvelle requête, sans le message flash.
     *
     * @var list<array{type: string, text: string}>
     */
    #[Locked]
    public array $flashMessages = [];

    public function mount(): void
    {
        foreach (self::FLASH_TYPES as $key => $type) {
            $text = session($key);

            if (is_string($text) && $text !== '') {
                $this->flashMessages[] = ['type' => $type, 'text' => $text];
            }
        }
    }

    /**
     * Choisit une offre : crée un achat « en attente » puis ouvre la page de paiement simulé.
     */
    public function choose(mixed $offerId, PurchaseService $purchases): void
    {
        $user = $this->user();
        $this->limitActions($user);

        try {
            // L'identifiant vient du navigateur : autre chose qu'un texte (requête forgée)
            // est refusé comme une offre inconnue, sans erreur 500.
            if (! is_string($offerId)) {
                throw new InvalidOfferException;
            }

            $purchase = $purchases->start($user, $offerId);
        } catch (InvalidOfferException|SubscriptionAlreadyActiveException $exception) {
            $this->addError('offer', $exception->getMessage());

            return;
        }

        $this->redirectRoute('credits.checkout', ['purchase' => $purchase->id]);
    }

    public function cancelSubscription(SubscriptionService $subscriptions): void
    {
        $user = $this->user();
        $this->limitActions($user);

        if ($subscriptions->cancel($user)) {
            session()->flash('status', __('credits.subscription_cancelled'));
        }

        $this->redirectRoute('credits.index');
    }

    public function render(CreditService $credits, OfferCatalog $catalog): View
    {
        $user = $this->user();
        $purchases = $this->purchasesOf($user);

        // Page au-delà de la dernière (?page=999, achat supprimé) : on montre la dernière.
        if ($purchases->isEmpty() && $purchases->currentPage() > 1) {
            $this->setPage(max(1, $purchases->lastPage()));
            $purchases = $this->purchasesOf($user);
        }

        return view('livewire.credits.credits-page', [
            'balance' => $credits->balance($user),
            'packs' => $catalog->packs(),
            'subscriptionOffer' => $catalog->subscription(),
            'subscription' => Subscription::query()->usable()->where('user_id', $user->id)->first(),
            'purchases' => $purchases,
        ]);
    }

    /**
     * @return LengthAwarePaginator<int, Purchase>
     */
    private function purchasesOf(User $user): LengthAwarePaginator
    {
        return $user->purchases()->with('invoice:id,purchase_id,number,pdf_path')->latest('id')->paginate((int) config('billing.per_page'));
    }

    private function user(): User
    {
        /** @var User $user */
        $user = Auth::user();

        return $user;
    }

    private function limitActions(User $user): void
    {
        $limits = [[
            'key' => 'billing-actions:'.$user->id,
            'max' => (int) config('billing.actions_per_minute'),
            'decay' => self::ACTION_DECAY_SECONDS,
        ]];

        $this->throwIfTooManyAttempts($limits, 'offer');
        $this->hitLimits($limits);
    }
}
