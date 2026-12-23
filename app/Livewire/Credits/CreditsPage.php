<?php

namespace App\Livewire\Credits;

use App\Exceptions\InvalidOfferException;
use App\Exceptions\SubscriptionAlreadyActiveException;
use App\Livewire\Concerns\LimitsAttempts;
use App\Models\Subscription;
use App\Models\User;
use App\Services\CreditService;
use App\Services\OfferCatalog;
use App\Services\PurchaseService;
use App\Services\SubscriptionService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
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

    /**
     * Choisit une offre : crée un achat « en attente » puis ouvre la page de paiement simulé.
     */
    public function choose(string $offerId, PurchaseService $purchases): void
    {
        $user = $this->user();
        $this->limitActions($user);

        try {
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

        return view('livewire.credits.credits-page', [
            'balance' => $credits->balance($user),
            'packs' => $catalog->packs(),
            'subscriptionOffer' => $catalog->subscription(),
            'subscription' => Subscription::query()->usable()->where('user_id', $user->id)->first(),
            'purchases' => $user->purchases()->with('invoice:id,purchase_id,number,pdf_path')->latest('id')->paginate((int) config('billing.per_page')),
        ]);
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
