@php
    $displayTimezone = config('app.display_timezone');
    $count = \App\Support\NumberFormat::integer(...);
    $statusTones = [
        'answered' => 'success',
        'empty_answer' => 'warning',
        'failed' => 'danger',
        'interrupted' => 'danger',
        'stopped_before_text' => 'warning',
        'stopped_after_text' => 'neutral',
        'not_found' => 'neutral',
        'no_sources' => 'neutral',
    ];
    $tokenCell = fn (?int $tokens): string => $tokens === null ? '—' : $count($tokens);
@endphp

<div>
    <x-page-header title="Coûts de l’IA" description="Les requêtes envoyées au modèle, leurs tokens et leur coût estimé, pour tous les comptes." />

    <x-admin-nav current="ai-costs" class="mt-6" />

    <x-alert type="info" class="mt-6">
        Coût de la génération seulement : la préparation de la recherche (documents et questions) n’est pas comptée. C’est une estimation selon la
        <a href="{{ route('admin.ai-pricing.index') }}" class="link">grille tarifaire</a>, pas une facture. Les tokens viennent de la réponse du modèle ; quand elle n’en donne pas, le coût est estimé à partir du texte et marqué « Estimé ».
    </x-alert>

    <form wire:submit.prevent class="mt-6 flex flex-wrap gap-3 *:min-w-0 *:grow">
        <x-field for="cost_from" label="Du" class="basis-36">
            <x-input type="date" wire:model.live="from" />
        </x-field>
        <x-field for="cost_to" label="Au" class="basis-36">
            <x-input type="date" wire:model.live="to" />
        </x-field>
        <x-field for="cost_user" label="Utilisateur (nom ou email)" class="basis-56">
            <x-input type="search" wire:model.live.debounce.300ms="user" maxlength="255" placeholder="Ex. : alice@" />
        </x-field>
        <x-field for="cost_model" label="Modèle" class="basis-40">
            <x-input as="select" wire:model.live="model">
                <option value="">Tous</option>
                @foreach ($modelChoices as $modelChoice)
                    <option value="{{ $modelChoice }}">{{ $modelChoice }}</option>
                @endforeach
            </x-input>
        </x-field>
        <x-field for="cost_status" label="Statut" class="basis-40">
            <x-input as="select" wire:model.live="status">
                <option value="">Tous</option>
                @foreach ($outcomes as $outcome)
                    <option value="{{ $outcome->value }}">{{ __('admin.ai_costs.statuses.'.$outcome->value) }}</option>
                @endforeach
            </x-input>
        </x-field>
    </form>

    @foreach ($warnings as $warning)
        <x-alert type="warning" class="mt-3">{{ $warning }}</x-alert>
    @endforeach

    @if ($exportRefusal !== '')
        <x-alert type="warning" class="mt-3">{{ $exportRefusal }}</x-alert>
    @endif

    @if ($accountId !== null)
        <div class="mt-3 flex flex-wrap items-center gap-2 text-sm text-muted">
            <span>
                Requêtes de
                @if ($accountFilter !== null)
                    <a href="{{ route('admin.users.show', $accountFilter->id) }}" class="link break-words">{{ $accountFilter->name }}</a>
                @else
                    compte n° {{ $accountId }} (supprimé)
                @endif
                seulement.
            </span>
            <button type="button" wire:click="clearAccount" class="link link-tap rounded-md">Voir tous les comptes</button>
        </div>
    @endif

    <p class="mt-4 text-sm text-muted">
        Période affichée : du {{ $periodFrom }} au {{ $periodTo }} (heure de Paris).
        @if ($isNarrowed || $accountId !== null)
            <button type="button" wire:click="resetFilters" class="link link-tap rounded-md">Réinitialiser les filtres</button>
        @endif
    </p>

    @if ($totals->requests > 0)
        <div class="mt-3 flex flex-wrap items-center gap-x-4 gap-y-2">
            @if ($exportTooLarge)
                <p class="text-sm text-muted">{{ __('admin.ai_costs.export.too_large_hint', ['max' => \App\Support\NumberFormat::integer($exportMaxRows)]) }}</p>
            @else
                <x-button :href="$exportUrl" variant="secondary" size="sm">Exporter en CSV</x-button>
                <p class="min-w-0 basis-80 grow text-xs text-muted">
                    Une ligne par requête de la période et des filtres affichés : identifiant et email du compte, modèle, statut, tokens, coût (génération seulement).
                    Le fichier contient des données personnelles et chaque export est enregistré dans le journal.
                </p>
            @endif
        </div>
    @endif

    <section class="mt-4" aria-labelledby="cost-totals-title">
        <h2 id="cost-totals-title" class="text-lg font-semibold text-ink">Totaux de la période</h2>
        <div class="mt-3 grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-4">
            <x-stat label="Requêtes" :value="$count($totals->requests)" />
            <x-stat label="Tokens en entrée" :value="$count($totals->inputTokens)" />
            <x-stat label="Tokens en sortie" :value="$count($totals->outputTokens)" />
            <x-stat label="Coût estimé" :value="$totals->hasKnownCost() ? \App\Support\MicroEuros::format($totals->costMicros) : '—'">
                @if ($totals->withoutCost > 0)
                    {{ trans_choice('{1} Hors :count requête sans coût.|[2,*] Hors :count requêtes sans coût.', $totals->withoutCost, ['count' => $count($totals->withoutCost)]) }}
                @else
                    Génération seulement.
                @endif
                @if ($totals->estimatedCost > 0)
                    {{ trans_choice('{1} Dont :count estimée à partir du texte.|[2,*] Dont :count estimées à partir du texte.', $totals->estimatedCost, ['count' => $count($totals->estimatedCost)]) }}
                @endif
            </x-stat>
        </div>
    </section>

    @if ($totals->requests === 0)
        <x-empty-state :title="$isNarrowed || $accountId !== null ? 'Aucune requête ne correspond à ces critères.' : 'Aucune requête IA sur cette période.'" icon="chart-bar" class="mt-6">
            Modifiez la période ou les filtres.
        </x-empty-state>
    @else
        <section class="mt-8" aria-labelledby="cost-chart-title">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <h2 id="cost-chart-title" class="text-lg font-semibold text-ink">Évolution par jour</h2>
                <div role="group" aria-label="Mesure du graphique" class="flex gap-2">
                    <x-button size="sm" :variant="$chartMetric === \App\Enums\CostChartMetric::Cost ? 'primary' : 'secondary'" :aria-pressed="$chartMetric === \App\Enums\CostChartMetric::Cost ? 'true' : 'false'" wire:click="chooseMetric('cout')">Coût</x-button>
                    <x-button size="sm" :variant="$chartMetric === \App\Enums\CostChartMetric::Requests ? 'primary' : 'secondary'" :aria-pressed="$chartMetric === \App\Enums\CostChartMetric::Requests ? 'true' : 'false'" wire:click="chooseMetric('requetes')">Requêtes</x-button>
                </div>
            </div>
            <div class="mt-3" wire:loading.class="opacity-60" wire:target="from,to,user,account,model,status,resetFilters,clearAccount,chooseMetric">
                <x-admin.day-chart :chart="$chart" />
            </div>
        </section>

        <div class="mt-8 grid grid-cols-1 gap-6 lg:grid-cols-2">
            <section aria-labelledby="cost-days-title" class="min-w-0">
                <h2 id="cost-days-title" class="text-lg font-semibold text-ink">Par jour</h2>
                <div class="mt-3 max-h-80 overflow-auto rounded-card border border-line bg-surface" tabindex="0" role="region" aria-label="Requêtes par jour, défilante">
                    <table class="w-full text-left text-sm">
                        <caption class="sr-only">Requêtes, tokens et coût de chaque jour de la période</caption>
                        <thead class="sticky top-0 border-b border-line bg-surface-muted text-xs font-medium text-muted">
                            <tr>
                                <th scope="col" class="px-2 py-2 sm:px-3">Jour</th>
                                <th scope="col" class="px-2 py-2 text-right sm:px-3">Requêtes</th>
                                <th scope="col" class="hidden px-2 py-2 text-right sm:px-3 sm:table-cell">Tokens</th>
                                <th scope="col" class="px-2 py-2 text-right sm:px-3">Coût</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-line">
                            @foreach (array_reverse($days, true) as $day => $dayTotals)
                                <tr wire:key="cost-day-{{ $day }}">
                                    <th scope="row" class="whitespace-nowrap px-2 py-2 sm:px-3 font-normal tabular-nums text-ink">{{ \Illuminate\Support\Carbon::parse($day)->format('d/m/Y') }}</th>
                                    <td class="px-2 py-2 text-right sm:px-3 tabular-nums">{{ $count($dayTotals->requests) }}</td>
                                    <td class="hidden px-2 py-2 text-right sm:px-3 tabular-nums sm:table-cell">{{ $count($dayTotals->inputTokens + $dayTotals->outputTokens) }}</td>
                                    <td class="px-2 py-2 text-right sm:px-3"><x-admin.cost-total :totals="$dayTotals" /></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </section>

            <section aria-labelledby="cost-users-title" class="min-w-0">
                <h2 id="cost-users-title" class="text-lg font-semibold text-ink">Par utilisateur</h2>
                <p class="mt-1 text-sm text-muted">Les {{ \App\Services\AiCostReport::TOP_USERS }} comptes les plus coûteux.</p>
                <div class="mt-3 overflow-x-auto rounded-card border border-line bg-surface">
                    <table class="w-full text-left text-sm">
                        <caption class="sr-only">Requêtes, tokens et coût de chaque compte</caption>
                        <thead class="border-b border-line bg-surface-muted text-xs font-medium text-muted">
                            <tr>
                                <th scope="col" class="px-2 py-2 sm:px-3">Compte</th>
                                <th scope="col" class="px-2 py-2 text-right sm:px-3">Requêtes</th>
                                <th scope="col" class="hidden px-2 py-2 text-right sm:px-3 sm:table-cell">Tokens</th>
                                <th scope="col" class="px-2 py-2 text-right sm:px-3">Coût</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-line">
                            @foreach ($users->top as $group)
                                <tr wire:key="cost-user-{{ $group->user?->id ?? 'deleted' }}">
                                    <th scope="row" class="px-2 py-2 sm:px-3 font-normal">
                                        @if ($group->user !== null)
                                            <a href="{{ route('admin.users.show', $group->user) }}" class="link flex min-h-11 items-center wrap-anywhere lg:min-h-6">{{ $group->user->name }}</a>
                                        @else
                                            <span class="text-muted">Comptes supprimés</span>
                                        @endif
                                    </th>
                                    <td class="px-2 py-2 text-right sm:px-3 tabular-nums">{{ $count($group->requests) }}</td>
                                    <td class="hidden px-2 py-2 text-right sm:px-3 tabular-nums sm:table-cell">{{ $count($group->inputTokens + $group->outputTokens) }}</td>
                                    <td class="px-2 py-2 text-right sm:px-3"><x-admin.cost-total :totals="$group" /></td>
                                </tr>
                            @endforeach
                            @if ($users->others !== null)
                                <tr>
                                    <th scope="row" class="px-2 py-2 sm:px-3 font-normal text-muted">Autres ({{ $count($users->othersGroupCount) }} {{ $users->othersGroupCount > 1 ? 'groupes' : 'groupe' }})</th>
                                    <td class="px-2 py-2 text-right sm:px-3 tabular-nums">{{ $count($users->others->requests) }}</td>
                                    <td class="hidden px-2 py-2 text-right sm:px-3 tabular-nums sm:table-cell">{{ $count($users->others->inputTokens + $users->others->outputTokens) }}</td>
                                    <td class="px-2 py-2 text-right sm:px-3"><x-admin.cost-total :totals="$users->others" /></td>
                                </tr>
                            @endif
                        </tbody>
                    </table>
                </div>
            </section>

            <section aria-labelledby="cost-models-title" class="min-w-0">
                <h2 id="cost-models-title" class="text-lg font-semibold text-ink">Par modèle</h2>
                <div class="mt-3 overflow-x-auto rounded-card border border-line bg-surface">
                    <table class="w-full text-left text-sm">
                        <caption class="sr-only">Requêtes, tokens et coût de chaque modèle</caption>
                        <thead class="border-b border-line bg-surface-muted text-xs font-medium text-muted">
                            <tr>
                                <th scope="col" class="px-2 py-2 sm:px-3">Modèle</th>
                                <th scope="col" class="px-2 py-2 text-right sm:px-3">Requêtes</th>
                                <th scope="col" class="hidden px-2 py-2 text-right sm:px-3 sm:table-cell">Tokens</th>
                                <th scope="col" class="px-2 py-2 text-right sm:px-3">Coût</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-line">
                            @foreach ($models as $modelName => $modelTotals)
                                <tr wire:key="cost-model-{{ $modelName }}">
                                    <th scope="row" class="px-2 py-2 sm:px-3 font-normal text-ink wrap-anywhere">{{ $modelName }}</th>
                                    <td class="px-2 py-2 text-right sm:px-3 tabular-nums">{{ $count($modelTotals->requests) }}</td>
                                    <td class="hidden px-2 py-2 text-right sm:px-3 tabular-nums sm:table-cell">{{ $count($modelTotals->inputTokens + $modelTotals->outputTokens) }}</td>
                                    <td class="px-2 py-2 text-right sm:px-3"><x-admin.cost-total :totals="$modelTotals" /></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </section>
        </div>
        @if ($totals->withoutCost > 0)
            <p class="mt-2 text-xs text-muted">Un astérisque (*) signale des requêtes sans coût, qui ne sont pas comptées dans le montant.</p>
        @endif

        <section class="mt-8" aria-labelledby="cost-list-title">
            <h2 id="cost-list-title" class="text-lg font-semibold text-ink">Les requêtes</h2>
            <p class="mt-1 text-sm text-muted" aria-live="polite">{{ $count($requests->total()) }} {{ $requests->total() > 1 ? 'requêtes' : 'requête' }}</p>

            <div wire:loading.class="opacity-60" wire:target="from,to,user,account,model,status,resetFilters,clearAccount,gotoPage,nextPage,previousPage">
                {{-- Grand écran : tableau. En dessous de xl, ses sept colonnes ne tiennent pas : cartes. --}}
                <div class="mt-3 hidden overflow-x-auto rounded-card border border-line bg-surface xl:block">
                    <table class="w-full text-left text-sm">
                        <caption class="sr-only">Requêtes IA, de la plus récente à la plus ancienne</caption>
                        <thead class="border-b border-line bg-surface-muted text-xs font-medium text-muted">
                            <tr>
                                <th scope="col" class="px-4 py-3">Date</th>
                                <th scope="col" class="px-4 py-3">Utilisateur</th>
                                <th scope="col" class="px-4 py-3">Modèle</th>
                                <th scope="col" class="px-4 py-3 text-right">Entrée</th>
                                <th scope="col" class="px-4 py-3 text-right">Sortie</th>
                                <th scope="col" class="px-4 py-3">Coût</th>
                                <th scope="col" class="px-4 py-3">Statut</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-line">
                            @foreach ($requests as $request)
                                <tr wire:key="cost-row-{{ $request->id }}" class="hover:bg-surface-muted">
                                    <td class="whitespace-nowrap px-4 py-3 tabular-nums text-muted">
                                        <time datetime="{{ $request->created_at?->toIso8601String() }}">{{ $request->created_at?->timezone($displayTimezone)->format('d/m/Y à H:i') }}</time>
                                    </td>
                                    <td class="px-4 py-3">
                                        @if ($request->user !== null)
                                            <a href="{{ route('admin.users.show', $request->user) }}" class="link link-tap wrap-anywhere">{{ $request->user->name }}</a>
                                            <x-email-address :address="$request->user->email" class="block text-xs text-muted" />
                                        @else
                                            <span class="text-muted">Compte supprimé</span>
                                        @endif
                                    </td>
                                    <td class="px-4 py-3 wrap-anywhere">{{ $request->model }}</td>
                                    <td class="px-4 py-3 text-right tabular-nums">{{ $tokenCell($request->input_tokens) }}</td>
                                    <td class="px-4 py-3 text-right tabular-nums">{{ $tokenCell($request->output_tokens) }}</td>
                                    <td class="px-4 py-3"><x-admin.ai-cost :micros="$request->estimated_cost_micros" :status="$request->cost_status" /></td>
                                    <td class="px-4 py-3">
                                        @if ($request->status !== null)
                                            <x-badge :tone="$statusTones[$request->status->value]">{{ __('admin.ai_costs.statuses.'.$request->status->value) }}</x-badge>
                                        @else
                                            <span class="text-muted">—</span>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                <ul class="mt-3 space-y-3 xl:hidden">
                    @foreach ($requests as $request)
                        <li wire:key="cost-card-{{ $request->id }}" class="rounded-card border border-line bg-surface p-4">
                            <div class="flex flex-wrap items-start justify-between gap-3">
                                <p class="min-w-0 text-sm tabular-nums text-muted">
                                    <time datetime="{{ $request->created_at?->toIso8601String() }}">{{ $request->created_at?->timezone($displayTimezone)->format('d/m/Y à H:i') }}</time>
                                </p>
                                @if ($request->status !== null)
                                    <x-badge :tone="$statusTones[$request->status->value]">{{ __('admin.ai_costs.statuses.'.$request->status->value) }}</x-badge>
                                @endif
                            </div>
                            <p class="mt-1 wrap-anywhere text-sm text-ink-soft">
                                @if ($request->user !== null)
                                    <a href="{{ route('admin.users.show', $request->user) }}" class="link link-tap">{{ $request->user->name }}</a>
                                @else
                                    <span class="text-muted">Compte supprimé</span>
                                @endif
                                · {{ $request->model }}
                            </p>
                            <dl class="mt-2 grid grid-cols-1 gap-1 text-sm sm:grid-cols-3">
                                <div class="flex justify-between gap-2 sm:block"><dt class="text-muted">Entrée</dt><dd class="tabular-nums text-ink">{{ $tokenCell($request->input_tokens) }}</dd></div>
                                <div class="flex justify-between gap-2 sm:block"><dt class="text-muted">Sortie</dt><dd class="tabular-nums text-ink">{{ $tokenCell($request->output_tokens) }}</dd></div>
                                <div class="flex justify-between gap-2 sm:block"><dt class="text-muted">Coût</dt><dd><x-admin.ai-cost :micros="$request->estimated_cost_micros" :status="$request->cost_status" /></dd></div>
                            </dl>
                        </li>
                    @endforeach
                </ul>
            </div>

            {{ $requests->links() }}
        </section>
    @endif
</div>
