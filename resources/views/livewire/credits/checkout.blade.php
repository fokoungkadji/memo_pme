<div class="mx-auto max-w-xl">
    <x-page-header title="Paiement simulé" />

    {{-- Mention permanente, pas un événement : role="note" (une alerte serait annoncée à chaque ouverture). --}}
    <x-alert type="warning" role="note" class="mt-4">
        <strong class="font-semibold">Simulation de démonstration.</strong>
        Aucun argent n’est prélevé et aucune carte bancaire n’est demandée : vous choisissez vous-même le résultat du paiement.
    </x-alert>

    <x-card title="Récapitulatif" heading-id="summary-title" class="mt-6">
        <dl class="mt-3 divide-y divide-line text-sm">
            <div class="flex justify-between gap-4 py-2">
                <dt class="text-muted">Offre</dt>
                <dd class="text-right font-medium text-ink">{{ $purchase->label }}</dd>
            </div>
            <div class="flex justify-between gap-4 py-2">
                <dt class="text-muted">Quantité</dt>
                <dd class="tabular-nums text-ink">{{ \App\Support\NumberFormat::integer($purchase->credits) }} {{ $purchase->credits > 1 ? 'requêtes' : 'requête' }}{{ $purchase->type === \App\Enums\PurchaseType::Subscription ? ' '.$periodLabel : '' }}</dd>
            </div>
            <div class="flex justify-between gap-4 py-2">
                <dt class="text-muted">Montant</dt>
                <dd class="text-lg font-semibold tabular-nums text-ink">{{ \App\Support\Money::format($purchase->amount_cents, $purchase->currency) }}</dd>
            </div>
        </dl>

        @if ($purchase->type === \App\Enums\PurchaseType::Subscription)
            <p class="mt-3 text-sm text-muted">{{ \App\Support\Money::format($purchase->amount_cents, $purchase->currency) }} {{ $periodLabel }}, renouvelé automatiquement, résiliable à tout moment.</p>
        @endif

        @error('payment')
            <x-focus-notice class="mt-4"><x-alert type="error">{{ $message }}</x-alert></x-focus-notice>
        @enderror

        @if ($isPending)
            <div class="mt-4 border-t border-line pt-4" wire:key="billing-{{ $buyer === null ? 'form' : 'summary' }}">
                <h3 class="text-sm font-semibold text-ink">Adresse de facturation</h3>

                @if ($buyer === null)
                    <p class="mt-1 text-sm text-muted">Elle est nécessaire pour établir votre facture. Elle est enregistrée dans votre profil et ne vous sera plus demandée.</p>
                    <livewire:billing.billing-address-form />
                @else
                    @if ($addressJustSaved)
                        <x-focus-notice class="mt-2"><x-alert type="success">{{ __('credits.billing_address.saved') }}</x-alert></x-focus-notice>
                    @endif
                    <address class="mt-1 text-sm not-italic text-ink wrap-anywhere">
                        {{ $buyer->companyName ?? $buyer->name }}<br>
                        @foreach ($buyer->address?->lines() ?? [] as $line)
                            {{ $line }}<br>
                        @endforeach
                    </address>
                    <p class="mt-1"><a href="{{ route('profile') }}" class="link link-tap text-sm">Modifier dans mon profil</a></p>
                @endif
            </div>

            @if ($buyer === null)
                <p class="mt-4 text-sm text-muted">Enregistrez votre adresse pour pouvoir payer.</p>
            @endif

            <div class="mt-6 flex flex-col gap-3 sm:flex-row">
                @if ($buyer !== null)
                    <x-button class="w-full sm:w-auto" wire:click="succeed" wire:loading.attr="disabled" wire:target="succeed,fail">
                        <x-icon name="check" />
                        Simuler un paiement réussi
                    </x-button>
                @endif
                <x-button variant="secondary" class="w-full sm:w-auto" wire:click="fail" wire:loading.attr="disabled" wire:target="succeed,fail">
                    <x-icon name="x-mark" />
                    Simuler un échec
                </x-button>
            </div>
        @else
            <x-alert :type="$purchase->status === \App\Enums\PaymentStatus::Paid ? 'success' : 'info'" class="mt-6">
                Ce paiement est déjà traité : {{ mb_strtolower(__('credits.status.'.$purchase->status->value)) }}.
            </x-alert>
        @endif

        <p class="mt-6 text-sm text-muted">
            Voir les <a href="{{ route('legal.terms') }}" class="link">conditions générales de vente</a>
            et la <a href="{{ route('legal.privacy') }}" class="link">politique de confidentialité</a>.
        </p>

        <p class="mt-6">
            <a href="{{ route('credits.index') }}" class="link link-tap text-sm">Retour à Requêtes et achats</a>
        </p>
    </x-card>
</div>
