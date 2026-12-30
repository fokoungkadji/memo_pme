<div>
    @php
        $timezone = config('app.display_timezone');
    @endphp

    <x-page-header title="Journal d’activité" description="Actions importantes de la plateforme, les plus récentes d’abord. Heures de Paris." />

    <x-admin-nav current="activity" class="mt-6" />

    <div class="mt-6 flex flex-wrap gap-3 *:min-w-0 *:grow">
        <x-field for="log_action" label="Action">
            <x-input as="select" wire:model.live="action">
                <option value="">Toutes</option>
                @foreach ($actions as $actionCase)
                    <option value="{{ $actionCase->value }}">{{ $actionCase->label() }}</option>
                @endforeach
            </x-input>
        </x-field>
        <x-field for="log_user" label="Email de l’utilisateur" class="basis-64">
            <x-input type="search" wire:model.live.debounce.300ms="user" maxlength="255" placeholder="Ex. : alice@" />
        </x-field>
        <x-field for="log_from" label="Du">
            <x-input type="date" wire:model.live="from" />
        </x-field>
        <x-field for="log_to" label="Au">
            <x-input type="date" wire:model.live="to" />
        </x-field>
        <x-field for="log_ip" label="Adresse IP (début)">
            <x-input type="search" wire:model.live.debounce.300ms="ip" maxlength="45" placeholder="Ex. : 203.0." inputmode="decimal" />
        </x-field>
    </div>

    @foreach ($filterWarnings as $warning)
        <x-alert type="warning" class="mt-3">{{ $warning }}</x-alert>
    @endforeach

    @if ($accountId !== null)
        <div class="mt-3 flex flex-wrap items-center gap-2 text-sm text-muted">
            <span>
                Actions du compte
                @if ($accountFilter !== null)
                    <a href="{{ route('admin.users.show', $accountFilter->id) }}" class="link break-words">{{ $accountFilter->name }}</a>
                @else
                    n° {{ $accountId }} (supprimé)
                @endif
                seulement.
            </span>
            <button type="button" wire:click="clearAccount" class="link link-tap rounded-md">Voir tous les comptes</button>
        </div>
    @endif

    <div class="mt-4 flex flex-wrap items-center justify-between gap-2">
        <p class="text-sm text-muted" aria-live="polite">
            {{ \App\Support\NumberFormat::integer($logs->total()) }} {{ $logs->total() > 1 ? 'actions' : 'action' }}
        </p>
        @if ($isFiltering)
            <button type="button" wire:click="resetFilters" class="link link-tap rounded-md text-sm">Effacer les filtres</button>
        @endif
    </div>

    @if ($logs->isEmpty())
        <x-empty-state :title="$isFiltering ? 'Aucune action ne correspond à ces critères.' : 'Le journal est vide.'" icon="magnifying-glass" class="mt-3" />
    @else
        <div wire:loading.class="opacity-60" wire:target="action,user,from,to,ip,account,clearAccount,resetFilters,gotoPage,nextPage,previousPage">
            {{-- Ordinateur : tableau. --}}
            <div class="mt-3 hidden overflow-x-auto rounded-card border border-line bg-surface xl:block">
                <table class="w-full text-left text-sm">
                    <thead class="border-b border-line bg-surface-muted text-xs font-medium text-muted">
                        <tr>
                            <th scope="col" class="px-4 py-3">Date</th>
                            <th scope="col" class="px-4 py-3">Action</th>
                            <th scope="col" class="px-4 py-3">Utilisateur</th>
                            <th scope="col" class="px-4 py-3">Cible</th>
                            <th scope="col" class="px-4 py-3">Adresse IP</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-line">
                        @foreach ($logs as $log)
                            <tr wire:key="log-row-{{ $log->id }}">
                                <td class="whitespace-nowrap px-4 py-3 tabular-nums text-muted">
                                    <time datetime="{{ $log->created_at?->toIso8601String() }}">{{ $log->created_at?->timezone($timezone)->format('d/m/Y à H:i:s') }}</time>
                                </td>
                                <td class="px-4 py-3 text-ink">
                                    {{ $log->action->label() }}
                                    @if ($log->channel === \App\Enums\ActivityChannel::Api)
                                        <x-badge tone="accent" :dot="false" class="ml-1" data-channel="api">API</x-badge>
                                    @endif
                                </td>
                                <td class="px-4 py-3"><div class="table-main-cell">@include('livewire.admin.partials.log-user', ['log' => $log])</div></td>
                                <td class="px-4 py-3"><div class="table-main-cell">@include('livewire.admin.partials.log-subject', ['log' => $log, 'subjects' => $subjects])</div></td>
                                <td class="whitespace-nowrap px-4 py-3 tabular-nums text-ink-soft">{{ $log->ip_address ?? '—' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            {{-- Mobile : cartes. --}}
            <ul class="mt-3 space-y-3 xl:hidden">
                @foreach ($logs as $log)
                    <li wire:key="log-card-{{ $log->id }}" class="rounded-card border border-line bg-surface p-4 text-sm">
                        <p class="font-medium text-ink">
                            {{ $log->action->label() }}
                            @if ($log->channel === \App\Enums\ActivityChannel::Api)
                                <x-badge tone="accent" :dot="false" class="ml-1" data-channel="api">API</x-badge>
                            @endif
                        </p>
                        <p class="mt-1 text-xs tabular-nums text-muted">
                            <time datetime="{{ $log->created_at?->toIso8601String() }}">{{ $log->created_at?->timezone($timezone)->format('d/m/Y à H:i:s') }}</time>
                            · {{ $log->ip_address ?? 'IP inconnue' }}
                        </p>
                        <p class="mt-2">@include('livewire.admin.partials.log-user', ['log' => $log])</p>
                        @if ($log->subject_type !== null)
                            <p class="mt-1">Cible : @include('livewire.admin.partials.log-subject', ['log' => $log, 'subjects' => $subjects])</p>
                        @endif
                    </li>
                @endforeach
            </ul>
        </div>

        {{ $logs->links() }}
    @endif
</div>
