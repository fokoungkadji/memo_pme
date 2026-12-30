@php
    $displayTimezone = config('app.display_timezone');
    $formatDate = fn (\Illuminate\Support\Carbon $date): string => $date->copy()->timezone($displayTimezone)->format('d/m/Y à H:i');
@endphp

<div>
    <x-page-header title="Tarifs de l’IA" description="Ce que coûte, en estimation, une requête à l’assistant. Changer un prix ajoute une ligne : l’ancienne reste dans l’historique." />

    <x-admin-nav current="ai-pricing" class="mt-6" />

    <x-alert type="info" class="mt-6">
        Coût de la génération seulement : la préparation de la recherche (documents et questions) n’est pas comptée. C’est une estimation, pas une facture : l’IA tourne sur la machine de l’application.
        Modifier un prix ne change jamais le coût des requêtes déjà enregistrées.
    </x-alert>

    @if ($missingPriceModel !== null)
        <x-alert type="warning" class="mt-4">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <span class="min-w-0 wrap-anywhere">Aucun prix en vigueur pour {{ $missingPriceModel }} : le coût de ses requêtes reste vide.</span>
                <x-button type="button" variant="secondary" size="sm" wire:click="defineMissingPrice">Définir un prix</x-button>
            </div>
        </x-alert>
    @endif

    <section class="mt-8" aria-labelledby="current-prices-title">
        <h2 id="current-prices-title" class="text-lg font-semibold text-ink">Prix en vigueur</h2>
        <p class="mt-1 text-sm text-muted">En euros par million de tokens.</p>

        @if ($current->isEmpty())
            <x-empty-state title="Aucun prix en vigueur." icon="credit-card" class="mt-3">
                Ajoutez un prix avec le formulaire ci-dessous.
            </x-empty-state>
        @else
            <div class="mt-3 hidden overflow-x-auto rounded-card border border-line bg-surface xl:block">
                <table class="w-full text-left text-sm">
                    <caption class="sr-only">Prix en vigueur de chaque modèle, en euros par million de tokens</caption>
                    <thead class="border-b border-line bg-surface-muted text-xs font-medium text-muted">
                        <tr>
                            <th scope="col" class="px-4 py-3">Modèle</th>
                            <th scope="col" class="px-4 py-3 text-right">Entrée</th>
                            <th scope="col" class="px-4 py-3 text-right">Sortie</th>
                            <th scope="col" class="px-4 py-3">Depuis le</th>
                            <th scope="col" class="px-4 py-3"><span class="sr-only">Action</span></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-line">
                        @foreach ($current as $line)
                            <tr wire:key="current-row-{{ $line->id }}" class="hover:bg-surface-muted">
                                <th scope="row" class="px-4 py-3 font-medium text-ink wrap-anywhere">{{ $line->model }}</th>
                                <td class="whitespace-nowrap px-4 py-3 text-right tabular-nums text-ink">{{ \App\Support\MicroEuros::format($line->input_price_micros) }}</td>
                                <td class="whitespace-nowrap px-4 py-3 text-right tabular-nums text-ink">{{ \App\Support\MicroEuros::format($line->output_price_micros) }}</td>
                                <td class="whitespace-nowrap px-4 py-3 tabular-nums text-muted">
                                    <time datetime="{{ $line->effective_from->toIso8601String() }}">{{ $formatDate($line->effective_from) }}</time>
                                </td>
                                <td class="px-4 py-3 text-right">
                                    <x-button type="button" variant="secondary" size="sm" wire:click="edit({{ $line->id }})">
                                        Modifier<span class="sr-only"> le prix de {{ $line->model }}</span>
                                    </x-button>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <ul class="mt-3 space-y-3 xl:hidden">
                @foreach ($current as $line)
                    <li wire:key="current-card-{{ $line->id }}" class="rounded-card border border-line bg-surface p-4">
                        <p class="font-medium text-ink wrap-anywhere">{{ $line->model }}</p>
                        <dl class="mt-2 grid grid-cols-1 gap-1 text-sm sm:grid-cols-2">
                            <div class="flex justify-between gap-3 sm:block">
                                <dt class="text-muted">Entrée</dt>
                                <dd class="tabular-nums text-ink">{{ \App\Support\MicroEuros::format($line->input_price_micros) }}</dd>
                            </div>
                            <div class="flex justify-between gap-3 sm:block">
                                <dt class="text-muted">Sortie</dt>
                                <dd class="tabular-nums text-ink">{{ \App\Support\MicroEuros::format($line->output_price_micros) }}</dd>
                            </div>
                        </dl>
                        <p class="mt-2 text-xs tabular-nums text-muted">
                            Depuis le <time datetime="{{ $line->effective_from->toIso8601String() }}">{{ $formatDate($line->effective_from) }}</time>
                        </p>
                        <div class="mt-3 border-t border-line pt-3">
                            <x-button type="button" variant="secondary" size="sm" wire:click="edit({{ $line->id }})">
                                Modifier<span class="sr-only"> le prix de {{ $line->model }}</span>
                            </x-button>
                        </div>
                    </li>
                @endforeach
            </ul>
        @endif
    </section>

    <x-card title="Ajouter ou modifier un prix" heading-id="pricing-form-title" class="mt-8">
        <p class="mt-1 text-sm text-muted">
            Un nouveau prix s’applique aux requêtes enregistrées à partir de sa date d’effet. L’ancien prix reste dans l’historique.
        </p>

        @if ($notice !== '')
            <x-focus-notice wire:key="ai-pricing-notice-{{ $noticeCount }}" class="mt-4">
                <x-alert type="success">{{ $notice }}</x-alert>
            </x-focus-notice>
        @endif

        @error('action')
            <x-alert type="error" class="mt-4">{{ $message }}</x-alert>
        @enderror

        <form wire:submit="save" x-data="focusFirstInvalid" x-on:submit="watchSubmit" class="mt-4 space-y-5" novalidate>
            <x-field for="pricing_model" label="Modèle" error="model"
                     help="Le nom que donne Ollama, par exemple llama3.2. Un modèle déjà dans la grille remplit ses prix. Le modèle de préparation de la recherche n’a pas de prix.">
                <x-input type="text" wire:model.blur="model" list="pricing-models" maxlength="255" required
                         autocomplete="off" autocapitalize="off" spellcheck="false" />
                <datalist id="pricing-models">
                    @foreach ($suggestions as $suggestion)
                        <option value="{{ $suggestion }}"></option>
                    @endforeach
                </datalist>
            </x-field>

            <div class="grid grid-cols-1 gap-5 sm:grid-cols-2">
                <x-field for="pricing_input" label="Prix d’entrée (€ par million de tokens)" error="inputPrice"
                         help="Lecture du prompt. Exemple : 0,43. Six décimales au plus.">
                    <x-input type="text" inputmode="decimal" wire:model.live.debounce.400ms="inputPrice" required autocomplete="off" />
                </x-field>
                <x-field for="pricing_output" label="Prix de sortie (€ par million de tokens)" error="outputPrice"
                         help="Écriture de la réponse. Exemple : 1,54.">
                    <x-input type="text" inputmode="decimal" wire:model.live.debounce.400ms="outputPrice" required autocomplete="off" />
                </x-field>
            </div>

            <x-field for="pricing_effective_from" label="Date d’effet" error="effectiveFrom"
                     help="Heure de Paris. Maintenant ou plus tard, jamais dans le passé. Laissez vide pour appliquer le prix tout de suite.">
                <x-input type="datetime-local" wire:model="effectiveFrom" />
            </x-field>

            <div aria-live="polite">
                @if ($previewCost !== null)
                    <p class="rounded-card bg-surface-muted p-3 text-sm text-ink-soft">
                        Une question type ({{ \App\Support\NumberFormat::integer($sampleInputTokens) }} tokens lus, {{ $sampleOutputTokens }} écrits)
                        coûterait environ <strong class="font-semibold text-ink">{{ \App\Support\NumberFormat::integer($previewCost) }} µ€</strong>
                        ({{ \App\Support\MicroEuros::format($previewCost) }}).
                    </p>
                @endif
            </div>

            <x-button type="submit" wire:loading.attr="disabled" class="w-full sm:w-auto">
                <span wire:loading.remove wire:target="save">Ajouter ce prix</span>
                <span wire:loading wire:target="save">Enregistrement…</span>
            </x-button>
        </form>
    </x-card>

    <section class="mt-8" aria-labelledby="history-title">
        <h2 id="history-title" class="text-lg font-semibold text-ink">Historique</h2>
        <p class="mt-1 text-sm text-muted" aria-live="polite">
            {{ \App\Support\NumberFormat::integer($history->total()) }} {{ $history->total() > 1 ? 'lignes' : 'ligne' }}. Une ligne ne se modifie ni ne se supprime jamais.
        </p>

        @if ($history->isEmpty())
            <x-empty-state title="La grille est vide." icon="credit-card" class="mt-3" />
        @else
            <div wire:loading.class="opacity-60" wire:target="gotoPage,nextPage,previousPage">
                <div class="mt-3 hidden overflow-x-auto rounded-card border border-line bg-surface xl:block">
                    <table class="w-full text-left text-sm">
                        <caption class="sr-only">Historique des prix, du plus récent au plus ancien</caption>
                        <thead class="border-b border-line bg-surface-muted text-xs font-medium text-muted">
                            <tr>
                                <th scope="col" class="px-4 py-3">Modèle</th>
                                <th scope="col" class="px-4 py-3 text-right">Entrée</th>
                                <th scope="col" class="px-4 py-3 text-right">Sortie</th>
                                <th scope="col" class="px-4 py-3">Date d’effet</th>
                                <th scope="col" class="px-4 py-3">État</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-line">
                            @foreach ($history as $line)
                                <tr wire:key="history-row-{{ $line->id }}" class="hover:bg-surface-muted">
                                    <th scope="row" class="px-4 py-3 font-medium text-ink wrap-anywhere">{{ $line->model }}</th>
                                    <td class="whitespace-nowrap px-4 py-3 text-right tabular-nums text-ink">{{ \App\Support\MicroEuros::format($line->input_price_micros) }}</td>
                                    <td class="whitespace-nowrap px-4 py-3 text-right tabular-nums text-ink">{{ \App\Support\MicroEuros::format($line->output_price_micros) }}</td>
                                    <td class="whitespace-nowrap px-4 py-3 tabular-nums text-muted">
                                        <time datetime="{{ $line->effective_from->toIso8601String() }}">{{ $formatDate($line->effective_from) }}</time>
                                    </td>
                                    <td class="px-4 py-3">
                                        @if ($line->effective_from->greaterThan($now))
                                            <x-badge tone="accent">À venir</x-badge>
                                        @elseif (in_array($line->id, $currentIds, true))
                                            <x-badge tone="success">En vigueur</x-badge>
                                        @else
                                            <x-badge tone="neutral">Remplacé</x-badge>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                <ul class="mt-3 space-y-3 xl:hidden">
                    @foreach ($history as $line)
                        <li wire:key="history-card-{{ $line->id }}" class="rounded-card border border-line bg-surface p-4">
                            <div class="flex items-start justify-between gap-3">
                                <p class="min-w-0 font-medium text-ink wrap-anywhere">{{ $line->model }}</p>
                                @if ($line->effective_from->greaterThan($now))
                                    <x-badge tone="accent">À venir</x-badge>
                                @elseif (in_array($line->id, $currentIds, true))
                                    <x-badge tone="success">En vigueur</x-badge>
                                @else
                                    <x-badge tone="neutral">Remplacé</x-badge>
                                @endif
                            </div>
                            <p class="mt-2 text-sm tabular-nums text-ink">
                                Entrée {{ \App\Support\MicroEuros::format($line->input_price_micros) }}, sortie {{ \App\Support\MicroEuros::format($line->output_price_micros) }}
                            </p>
                            <p class="mt-1 text-xs tabular-nums text-muted">
                                À partir du <time datetime="{{ $line->effective_from->toIso8601String() }}">{{ $formatDate($line->effective_from) }}</time>
                            </p>
                        </li>
                    @endforeach
                </ul>
            </div>

            {{ $history->links() }}
        @endif
    </section>

    <x-card title="Comment lire le coût d’une requête" heading-id="cost-help-title" class="mt-8">
        <dl class="mt-3 space-y-3 text-sm">
            <div>
                <dt class="font-medium text-ink">Calculé</dt>
                <dd class="text-muted">L’API du modèle a donné le nombre de tokens lus et écrits : le coût est exact au prix de la grille.</dd>
            </div>
            <div>
                <dt class="font-medium text-ink">Estimé</dt>
                <dd class="text-muted">Réponse arrêtée ou coupée, mais du texte est arrivé : les tokens sont estimés à partir du texte et le coût est marqué comme estimé.</dd>
            </div>
            <div>
                <dt class="font-medium text-ink">Vide, sans tokens</dt>
                <dd class="text-muted">Échec ou arrêt avant le premier mot : on ne sait pas si le modèle a travaillé, rien n’est inventé.</dd>
            </div>
            <div>
                <dt class="font-medium text-ink">Vide, sans prix</dt>
                <dd class="text-muted">Aucun prix en vigueur pour le modèle à cette date. La réponse est enregistrée normalement : ajoutez un prix pour les requêtes suivantes.</dd>
            </div>
        </dl>
    </x-card>
</div>
