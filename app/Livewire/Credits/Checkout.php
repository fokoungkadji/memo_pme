<?php

namespace App\Livewire\Credits;

use App\Enums\PaymentStatus;
use App\Exceptions\MissingBillingAddressException;
use App\Exceptions\SubscriptionAlreadyActiveException;
use App\Livewire\Concerns\LimitsAttempts;
use App\Models\Purchase;
use App\Models\User;
use App\Services\OfferCatalog;
use App\Services\PurchaseService;
use App\Support\BuyerSnapshot;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Page de paiement SIMULÉ : deux boutons, aucun champ de carte (ni réel ni factice).
 *
 * L'achat est toujours chargé par la relation de l'utilisateur connecté : celui d'un
 * autre donne une 404. L'identifiant est verrouillé, et chaque action recharge l'achat
 * puis redemande la PurchasePolicy. L'idempotence est dans `PurchaseService` : un
 * double clic ou un rechargement ne crédite qu'une fois.
 */
#[Layout('components.layouts.app')]
#[Title('Paiement')]
class Checkout extends Component
{
    use LimitsAttempts;

    private const ACTION_DECAY_SECONDS = 60;

    #[Locked]
    public int $purchaseId;

    /** L'adresse vient d'être saisie sur cette page : un message le confirme et prend le focus. */
    #[Locked]
    public bool $addressJustSaved = false;

    #[On('billing-address-saved')]
    public function showSavedAddress(): void
    {
        $this->addressJustSaved = true;
    }

    public function mount(int $purchase): void
    {
        $this->purchaseId = $purchase;
        $this->purchase();
    }

    public function succeed(PurchaseService $purchases): void
    {
        $purchase = $this->purchase();
        $this->authorize('pay', $purchase);
        $this->limitActions();

        try {
            $completed = $purchases->complete($purchase);
        } catch (SubscriptionAlreadyActiveException|MissingBillingAddressException $exception) {
            $this->addError('payment', $exception->getMessage());

            return;
        }

        session()->flash($completed ? 'status' : 'info', $completed ? __('credits.payment_succeeded') : __('credits.already_processed'));
        $this->redirectRoute('credits.index');
    }

    public function fail(PurchaseService $purchases): void
    {
        $purchase = $this->purchase();
        $this->authorize('pay', $purchase);
        $this->limitActions();

        $failed = $purchases->fail($purchase);

        session()->flash($failed ? 'warning' : 'info', $failed ? __('credits.payment_failed') : __('credits.already_processed'));
        $this->redirectRoute('credits.index');
    }

    public function render(OfferCatalog $catalog): View
    {
        $purchase = $this->purchase();
        /** @var User $user */
        $user = Auth::user();

        return view('livewire.credits.checkout', [
            'buyer' => $user->hasBillingAddress() ? BuyerSnapshot::fromUser($user) : null,
            'purchase' => $purchase,
            'isPending' => $purchase->status === PaymentStatus::Pending,
            'periodLabel' => $catalog->subscriptionPeriodLabel(),
        ]);
    }

    private function purchase(): Purchase
    {
        /** @var User $user */
        $user = Auth::user();
        $purchase = $user->purchases()->findOrFail($this->purchaseId);
        $this->authorize('view', $purchase);

        return $purchase;
    }

    private function limitActions(): void
    {
        /** @var User $user */
        $user = Auth::user();
        $limits = [[
            'key' => 'billing-actions:'.$user->id,
            'max' => (int) config('billing.actions_per_minute'),
            'decay' => self::ACTION_DECAY_SECONDS,
        ]];

        $this->throwIfTooManyAttempts($limits, 'payment');
        $this->hitLimits($limits);
    }
}
