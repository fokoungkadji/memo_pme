@php
    $displayTimezone = config('app.display_timezone');
    $statusTones = ['pending' => 'warning', 'paid' => 'success', 'failed' => 'danger', 'refunded' => 'neutral'];
@endphp

<div>
    <x-page-header title="Requêtes et achats" description="Chaque question posée à l’assistant consomme une requête : d’abord vos requêtes offertes, puis votre abonnement, puis vos requêtes achetées." />

    {{-- Message d'une action (paiement, résiliation), sous le titre ; il reçoit le focus après la redirection. --}}
    @foreach ($flashMessages as $flash)
        <x-focus-notice class="mt-4"><x-alert :type="$flash['type']">{{ $flash['text'] }}</x-alert></x-focus-notice>
    @endforeach

    <x-alert type="info" class="mt-4">
        Paiement de démonstration : aucun argent n’est prélevé et aucune carte bancaire n’est demandée.
    </x-alert>

    <section class="mt-6" aria-labelledby="balance-title">
        <h2 id="balance-title" class="sr-only">Mon solde</h2>
        <div class="grid grid-cols-2 gap-3 lg:grid-cols-4">
            <x-stat label="Requêtes disponibles" :value="\App\Support\NumberFormat::integer($balance->total())">au total</x-stat>
            <x-stat label="Requêtes offertes" :value="\App\Support\NumberFormat::integer($balance->freeRequests)">consommées en premier</x-stat>
            <x-stat label="Abonnement" :value="\App\Support\NumberFormat::integer($balance->subscriptionRequests)">
                @if ($balance->subscriptionEndsAt !== null)
                    jusqu’au {{ \App\Support\SubscriptionPeriod::lastDay($balance->subscriptionEndsAt)->timezone($displayTimezone)->format('d/m/Y') }} inclus
                @else
                    aucun abonnement en cours
                @endif
            </x-stat>
            <x-stat label="Requêtes achetées" :value="\App\Support\NumberFormat::integer($balance->credits)">consommées en dernier</x-stat>
        </div>
    </section>

    @error('offer')
        <x-focus-notice class="mt-4"><x-alert type="error">{{ $message }}</x-alert></x-focus-notice>
    @enderror

    <section class="mt-8" aria-labelledby="packs-title">
        <h2 id="packs-title" class="text-lg font-semibold text-ink">Packs de requêtes</h2>
        <p class="mt-1 text-sm text-muted">Les requêtes achetées n’expirent pas.</p>

        <ul class="mt-4 grid grid-cols-1 gap-3 md:grid-cols-3">
            @foreach ($packs as $pack)
                <li wire:key="pack-{{ $pack->id }}" class="flex flex-col rounded-card border border-line bg-surface p-5">
                    <p class="font-medium text-ink">{{ $pack->label }}</p>
                    <p class="mt-2 text-2xl font-semibold tabular-nums text-ink">{{ $pack->formattedPrice() }}</p>
                    <p class="mt-1 text-sm text-muted">soit {{ $pack->formattedUnitPrice() }} la requête</p>
                    <x-button class="mt-4 w-full" wire:click="choose('{{ $pack->id }}')" wire:loading.attr="disabled" wire:target="choose">
                        Acheter
                        <span class="sr-only">{{ $pack->label }}</span>
                    </x-button>
                </li>
            @endforeach
        </ul>
    </section>

    <x-card :title="$subscriptionOffer->label" heading-id="subscription-title" class="mt-8">
        <p class="mt-1 text-sm text-muted">
            {{ \App\Support\NumberFormat::integer($subscriptionOffer->requests) }} requêtes {{ $periodLabel }} pour {{ $subscriptionOffer->formattedPrice() }}.
            Le quota est remis à zéro à chaque renouvellement.
        </p>

        @if ($subscription === null)
            <x-button class="mt-4 w-full sm:w-auto" wire:click="choose('{{ $subscriptionOffer->id }}')" wire:loading.attr="disabled" wire:target="choose">
                Souscrire à l’abonnement
            </x-button>
        @else
            <dl class="mt-4 grid grid-cols-1 gap-2 text-sm sm:grid-cols-3">
                <div>
                    <dt class="text-muted">Début</dt>
                    <dd class="tabular-nums text-ink">{{ $subscription->started_at->timezone($displayTimezone)->format('d/m/Y') }}</dd>
                </div>
                <div>
                    <dt class="text-muted">{{ $subscription->status === \App\Enums\SubscriptionStatus::Cancelled ? 'Fin' : 'Prochain renouvellement' }}</dt>
                    <dd class="tabular-nums text-ink">
                        @if ($subscription->status === \App\Enums\SubscriptionStatus::Cancelled)
                            {{ \App\Support\SubscriptionPeriod::lastDay($subscription->current_period_ends_at)->timezone($displayTimezone)->format('d/m/Y') }} inclus
                        @else
                            {{ $subscription->current_period_ends_at->timezone($displayTimezone)->format('d/m/Y') }}
                        @endif
                    </dd>
                </div>
                <div>
                    <dt class="text-muted">Requêtes restantes</dt>
                    <dd class="tabular-nums text-ink">{{ \App\Support\NumberFormat::integer($subscription->requests_left) }} sur {{ \App\Support\NumberFormat::integer($subscription->requests_per_period) }}</dd>
                </div>
            </dl>

            @if ($subscription->status === \App\Enums\SubscriptionStatus::Cancelled)
                <x-badge tone="warning" class="mt-4">Résilié : utilisable jusqu’à la fin de la période</x-badge>
            @else
                <x-confirm-modal id="cancel-subscription-confirmation" title="Résilier l’abonnement ?">
                    <x-slot:trigger>
                        <x-button variant="secondary" x-on:click="show()" aria-haspopup="dialog" aria-controls="cancel-subscription-confirmation" class="mt-4 w-full sm:w-auto">
                            Résilier l’abonnement
                        </x-button>
                    </x-slot:trigger>

                    <p class="text-sm text-muted">L’abonnement ne sera plus renouvelé. Vos requêtes restantes restent utilisables jusqu’au {{ \App\Support\SubscriptionPeriod::lastDay($subscription->current_period_ends_at)->timezone($displayTimezone)->format('d/m/Y') }} inclus, sans remboursement.</p>

                    <x-slot:actions>
                        <x-button variant="secondary" x-on:click="cancel()">Garder l’abonnement</x-button>
                        <x-button variant="danger" wire:click="cancelSubscription" wire:loading.attr="disabled">Résilier</x-button>
                    </x-slot:actions>
                </x-confirm-modal>
            @endif
        @endif
    </x-card>

    {{-- Rafraîchi toutes les 5 s seulement tant qu'une facture payée n'a pas son PDF. --}}
    <section class="mt-8" aria-labelledby="history-title"
        @if ($purchases->contains(fn ($purchase): bool => $purchase->status === \App\Enums\PaymentStatus::Paid && $purchase->invoice?->pdf_path === null)) wire:poll.5s @endif>
        <h2 id="history-title" class="text-lg font-semibold text-ink">Historique de mes achats</h2>

        @if ($purchases->isEmpty())
            <x-empty-state title="Aucun achat pour le moment." icon="credit-card" class="mt-4">
                Vos achats apparaîtront ici dès votre premier paiement.
            </x-empty-state>
        @else
            <ul class="mt-4 space-y-3">
                @foreach ($purchases as $purchase)
                    <li wire:key="purchase-{{ $purchase->id }}" class="flex flex-wrap items-start justify-between gap-3 rounded-card border border-line bg-surface p-4">
                        <div class="min-w-0">
                            <p class="break-words font-medium text-ink">{{ $purchase->label }}</p>
                            <p class="mt-1 text-xs tabular-nums text-muted">
                                @php($purchaseDate = $purchase->paid_at ?? $purchase->created_at)
                                <time datetime="{{ $purchaseDate?->toIso8601String() }}">{{ $purchaseDate?->timezone($displayTimezone)->format('d/m/Y à H:i') }}</time>
                                · {{ \App\Support\NumberFormat::integer($purchase->credits) }} {{ $purchase->credits > 1 ? 'requêtes' : 'requête' }}{{ $purchase->type === \App\Enums\PurchaseType::Subscription ? ' '.$periodLabel : '' }}
                            </p>
                        </div>
                        <div class="flex flex-wrap items-center gap-3">
                            <span class="font-medium tabular-nums text-ink">{{ \App\Support\Money::format($purchase->amount_cents, $purchase->currency) }}</span>
                            <x-badge :tone="$statusTones[$purchase->status->value]">{{ __('credits.status.'.$purchase->status->value) }}</x-badge>
                            @if ($purchase->status === \App\Enums\PaymentStatus::Pending)
                                <x-button size="sm" variant="secondary" :href="route('credits.checkout', $purchase)">Reprendre</x-button>
                            @endif
                        </div>
                        <x-invoice-link :purchase="$purchase" class="basis-full border-t border-line pt-3" />
                    </li>
                @endforeach
            </ul>

            {{ $purchases->links() }}
        @endif
    </section>
</div>
