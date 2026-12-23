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
                <dd class="tabular-nums text-ink">{{ \App\Support\NumberFormat::integer($purchase->credits) }} {{ $purchase->credits > 1 ? 'requêtes' : 'requête' }}{{ $purchase->type === \App\Enums\PurchaseType::Subscription ? ' par mois' : '' }}</dd>
            </div>
            <div class="flex justify-between gap-4 py-2">
                <dt class="text-muted">Montant</dt>
                <dd class="text-lg font-semibold tabular-nums text-ink">{{ \App\Support\Money::format($purchase->amount_cents, $purchase->currency) }}</dd>
            </div>
        </dl>

        @error('payment')
            <x-focus-notice class="mt-4"><x-alert type="error">{{ $message }}</x-alert></x-focus-notice>
        @enderror

        @if ($isPending)
            <div class="mt-6 flex flex-col gap-3 sm:flex-row">
                <x-button class="w-full sm:w-auto" wire:click="succeed" wire:loading.attr="disabled" wire:target="succeed,fail">
                    <x-icon name="check" />
                    Simuler un paiement réussi
                </x-button>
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

        <p class="mt-6">
            <a href="{{ route('credits.index') }}" class="link text-sm">Retour à Crédits et achats</a>
        </p>
    </x-card>
</div>
