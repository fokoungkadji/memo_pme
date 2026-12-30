@php
    $statusTones = ['pending' => 'warning', 'paid' => 'success', 'failed' => 'danger', 'refunded' => 'neutral'];
    $displayTimezone = config('app.display_timezone');
@endphp

<div>
    <x-page-header title="Tous les achats" description="Les achats de tous les comptes (paiement simulé de démonstration : aucun argent réel)." />

    <x-admin-nav current="purchases" class="mt-6" />

    <div class="mt-6 flex flex-wrap gap-3 *:min-w-0 *:grow">
        <x-field for="purchase_search" label="Rechercher (offre, acheteur)" class="basis-64">
            <x-input type="search" wire:model.live.debounce.300ms="search" maxlength="255" placeholder="Ex. : pack ou martin" />
        </x-field>
        <x-field for="purchase_status" label="Statut">
            <x-input as="select" wire:model.live="status">
                <option value="">Tous</option>
                @foreach (\App\Enums\PaymentStatus::cases() as $paymentStatus)
                    <option value="{{ $paymentStatus->value }}">{{ __('credits.status.'.$paymentStatus->value) }}</option>
                @endforeach
            </x-input>
        </x-field>
        <x-field for="purchase_type" label="Type">
            <x-input as="select" wire:model.live="type">
                <option value="">Tous</option>
                <option value="{{ \App\Enums\PurchaseType::CreditPack->value }}">Pack de requêtes</option>
                <option value="{{ \App\Enums\PurchaseType::Subscription->value }}">Abonnement</option>
            </x-input>
        </x-field>
    </div>

    @if ($accountId !== null)
        <div class="mt-3 flex flex-wrap items-center gap-2 text-sm text-muted">
            <span>
                Achats de
                @if ($accountFilter !== null)
                    <a href="{{ route('admin.users.show', $accountFilter->id) }}" class="link wrap-anywhere">{{ $accountFilter->name }}</a>
                @else
                    compte n° {{ $accountId }} (supprimé)
                @endif
                seulement.
            </span>
            <button type="button" wire:click="clearAccount" class="link link-tap rounded-md">Voir tous les comptes</button>
        </div>
    @endif

    <p class="mt-4 text-sm text-muted" aria-live="polite">
        {{ \App\Support\NumberFormat::integer($purchases->total()) }} {{ $purchases->total() > 1 ? 'achats' : 'achat' }}
    </p>

    @if ($purchases->isEmpty())
        <x-empty-state :title="$isFiltering ? 'Aucun achat ne correspond à ces critères.' : 'Aucun achat pour le moment.'" icon="credit-card" class="mt-3">
            @if ($isFiltering)
                Modifiez la recherche ou les filtres.
            @endif
        </x-empty-state>
    @else
        <div wire:loading.class="opacity-60" wire:target="search,status,type,account,clearAccount,gotoPage,nextPage,previousPage">
            {{-- Grand écran : tableau. En dessous de xl, ses six colonnes ne tiennent pas (facture coupée à 768 px) : cartes. --}}
            <div class="relative mt-3 hidden overflow-x-auto rounded-card border border-line bg-surface xl:block">
                <table class="w-full text-left text-sm">
                    <thead class="border-b border-line bg-surface-muted text-xs font-medium text-muted">
                        <tr>
                            <th scope="col" class="px-4 py-3">Offre</th>
                            <th scope="col" class="px-4 py-3">Acheteur</th>
                            <th scope="col" class="px-4 py-3 text-right">Montant</th>
                            <th scope="col" class="px-4 py-3">Statut</th>
                            <th scope="col" class="px-4 py-3">Date</th>
                            <th scope="col" class="px-4 py-3">Facture</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-line">
                        @foreach ($purchases as $purchase)
                            <tr wire:key="purchase-row-{{ $purchase->id }}" class="hover:bg-surface-muted">
                                <td class="px-4 py-3 font-medium">
                                    <span class="table-main-cell wrap-anywhere text-ink">{{ $purchase->label }}</span>
                                    <span class="block text-xs font-normal tabular-nums text-muted">{{ \App\Support\NumberFormat::integer($purchase->credits) }} {{ $purchase->credits > 1 ? 'requêtes' : 'requête' }}</span>
                                </td>
                                <td class="px-4 py-3">
                                    @if ($purchase->user !== null)
                                        <a href="{{ route('admin.users.show', $purchase->user) }}" class="link link-tap wrap-anywhere">{{ $purchase->user->name }}</a>
                                        <x-email-address :address="$purchase->user->email" class="block text-xs text-muted" />
                                    @else
                                        <span class="text-muted">Compte supprimé</span>
                                    @endif
                                </td>
                                <td class="whitespace-nowrap px-4 py-3 text-right tabular-nums text-ink">{{ \App\Support\Money::format($purchase->amount_cents, $purchase->currency) }}</td>
                                <td class="px-4 py-3"><x-badge :tone="$statusTones[$purchase->status->value]">{{ __('credits.status.'.$purchase->status->value) }}</x-badge></td>
                                <td class="whitespace-nowrap px-4 py-3 tabular-nums text-muted">
                                    <time datetime="{{ ($purchase->paid_at ?? $purchase->created_at)?->toIso8601String() }}">{{ ($purchase->paid_at ?? $purchase->created_at)?->timezone($displayTimezone)->format('d/m/Y à H:i') }}</time>
                                </td>
                                <td class="px-4 py-3">
                                    <x-invoice-link :purchase="$purchase" :admin="true" />
                                    @if ($purchase->status !== \App\Enums\PaymentStatus::Paid)
                                        <span class="text-muted">—</span>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            {{-- Téléphone, tablette et petit portable : cartes. --}}
            <ul class="mt-3 space-y-3 xl:hidden">
                @foreach ($purchases as $purchase)
                    <li wire:key="purchase-card-{{ $purchase->id }}" class="rounded-card border border-line bg-surface p-4">
                        <div class="flex items-start justify-between gap-3">
                            <p class="min-w-0 wrap-anywhere font-medium text-ink">{{ $purchase->label }}</p>
                            <x-badge :tone="$statusTones[$purchase->status->value]">{{ __('credits.status.'.$purchase->status->value) }}</x-badge>
                        </div>
                        <p class="mt-1 wrap-anywhere text-sm text-ink-soft">
                            @if ($purchase->user !== null)
                                <a href="{{ route('admin.users.show', $purchase->user) }}" class="link link-tap">{{ $purchase->user->name }}</a>
                            @else
                                <span class="text-muted">Compte supprimé</span>
                            @endif
                        </p>
                        <p class="mt-2 text-sm font-medium tabular-nums text-ink">{{ \App\Support\Money::format($purchase->amount_cents, $purchase->currency) }}</p>
                        <p class="mt-1 text-xs tabular-nums text-muted">
                            <time datetime="{{ ($purchase->paid_at ?? $purchase->created_at)?->toIso8601String() }}">{{ ($purchase->paid_at ?? $purchase->created_at)?->timezone($displayTimezone)->format('d/m/Y à H:i') }}</time>
                        </p>
                        <x-invoice-link :purchase="$purchase" :admin="true" class="mt-3 border-t border-line pt-3" />
                    </li>
                @endforeach
            </ul>
        </div>

        {{ $purchases->links() }}
    @endif
</div>
