<div>
    <x-page-header title="Utilisateurs" description="Tous les comptes de la plateforme : consultez une fiche pour désactiver ou supprimer un compte." />

    @if (session('status'))
        <x-focus-notice class="mt-4"><x-alert type="success">{{ session('status') }}</x-alert></x-focus-notice>
    @endif

    <x-admin-nav current="users" class="mt-6" />

    <div class="mt-6 flex flex-wrap gap-3 *:min-w-0 *:grow">
        <x-field for="user_search" label="Rechercher (nom, email)" class="basis-64">
            <x-input type="search" wire:model.live.debounce.300ms="search" maxlength="255" placeholder="Ex. : martin" />
        </x-field>
        <x-field for="user_role" label="Rôle">
            <x-input as="select" wire:model.live="role">
                <option value="">Tous</option>
                <option value="user">Utilisateur</option>
                <option value="admin">Administrateur</option>
            </x-input>
        </x-field>
        <x-field for="user_status" label="Statut">
            <x-input as="select" wire:model.live="status">
                <option value="">Tous</option>
                <option value="active">Actif</option>
                <option value="inactive">Désactivé</option>
            </x-input>
        </x-field>
        <x-field for="user_verification" label="Email">
            <x-input as="select" wire:model.live="verification">
                <option value="">Tous</option>
                <option value="verified">Validé</option>
                <option value="unverified">Non validé</option>
            </x-input>
        </x-field>
        <x-field for="user_sort" label="Trier">
            <x-input as="select" wire:model.live="sort">
                <option value="recent">Inscription récente</option>
                <option value="oldest">Inscription ancienne</option>
                <option value="name">Nom (A à Z)</option>
                <option value="email">Email (A à Z)</option>
                <option value="documents">Nombre de documents</option>
            </x-input>
        </x-field>
    </div>

    <p class="mt-4 text-sm text-muted" aria-live="polite">
        {{ \App\Support\NumberFormat::integer($users->total()) }} {{ $users->total() > 1 ? 'comptes' : 'compte' }}
    </p>

    @if ($users->isEmpty())
        <x-empty-state :title="$isFiltering ? 'Aucun compte ne correspond à ces critères.' : 'Aucun compte.'" icon="magnifying-glass" class="mt-3">
            Modifiez la recherche ou les filtres.
        </x-empty-state>
    @else
        <div wire:loading.class="opacity-60" wire:target="search,role,status,verification,sort,gotoPage,nextPage,previousPage">
            {{-- Ordinateur : tableau. --}}
            <div class="relative mt-3 hidden overflow-x-auto rounded-card border border-line bg-surface xl:block">
                <table class="w-full text-left text-sm">
                    <thead class="border-b border-line bg-surface-muted text-xs font-medium text-muted">
                        <tr>
                            <th scope="col" class="px-4 py-3">Nom</th>
                            <th scope="col" class="px-4 py-3">Email</th>
                            <th scope="col" class="px-4 py-3">Statut</th>
                            <th scope="col" class="px-4 py-3 text-right">Documents</th>
                            <th scope="col" class="px-4 py-3">Inscription</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-line">
                        @foreach ($users as $user)
                            <tr wire:key="user-row-{{ $user->id }}" class="hover:bg-surface-muted">
                                <td class="px-4 py-3 font-medium">
                                    <span class="table-main-cell"><a href="{{ route('admin.users.show', $user) }}" class="link wrap-anywhere">{{ $user->name }}</a></span>
                                </td>
                                <td class="px-4 py-3 text-ink-soft"><x-email-address :address="$user->email" class="table-main-cell wrap-anywhere" /></td>
                                <td class="px-4 py-3"><x-admin.user-status :user="$user" /></td>
                                <td class="px-4 py-3 text-right tabular-nums">{{ $user->documents_count }}</td>
                                <td class="whitespace-nowrap px-4 py-3 tabular-nums text-muted">
                                    <time datetime="{{ $user->created_at?->toIso8601String() }}">{{ $user->created_at?->timezone(config('app.display_timezone'))->format('d/m/Y') }}</time>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            {{-- Mobile : cartes. --}}
            <ul class="mt-3 space-y-3 xl:hidden">
                @foreach ($users as $user)
                    <li wire:key="user-card-{{ $user->id }}">
                        <a href="{{ route('admin.users.show', $user) }}" class="group block rounded-card border border-line bg-surface p-4 transition-colors hover:border-accent">
                            <p class="wrap-anywhere font-medium text-ink group-hover:text-accent">{{ $user->name }}</p>
                            <p class="mt-0.5 text-sm text-ink-soft"><x-email-address :address="$user->email" /></p>
                            <x-admin.user-status :user="$user" class="mt-2" />
                            <p class="mt-2 text-xs tabular-nums text-muted">
                                {{ $user->documents_count }} {{ $user->documents_count > 1 ? 'documents' : 'document' }} ·
                                inscrit le <time datetime="{{ $user->created_at?->toIso8601String() }}">{{ $user->created_at?->timezone(config('app.display_timezone'))->format('d/m/Y') }}</time>
                            </p>
                        </a>
                    </li>
                @endforeach
            </ul>
        </div>

        {{ $users->links() }}
    @endif
</div>
