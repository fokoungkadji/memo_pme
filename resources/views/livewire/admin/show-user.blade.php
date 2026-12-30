<div>
    @php
        $timezone = config('app.display_timezone');
    @endphp

    <a href="{{ route('admin.users.index') }}" class="link inline-flex min-h-11 items-center gap-1.5 rounded-md text-sm lg:min-h-0">
        <x-icon name="arrow-left" size="size-4" />
        Utilisateurs
    </a>

    <x-page-header :title="$account->name" class="mt-3" />

    <x-admin-nav current="users" class="mt-6" />

    <div class="mt-6 grid grid-cols-1 gap-6 lg:grid-cols-3">
        <div class="space-y-6 lg:col-span-2">
            @if ($notice !== null)
                {{-- Le bouton cliqué disparaît avec l'action : le focus passe au message (focusOnShow). --}}
                <x-focus-notice wire:key="status-notice-{{ $noticeCount }}">
                    <x-alert type="success">{{ $notice }}</x-alert>
                </x-focus-notice>
            @endif

            @error('action')
                <x-alert type="error">{{ $message }}</x-alert>
            @enderror

            <x-card title="Informations" heading-id="account-details-title">
                <x-admin.user-status :user="$account" class="mt-3" />

                <dl class="mt-4 grid grid-cols-1 gap-3 text-sm sm:grid-cols-3">
                    <dt class="font-medium text-muted">Email</dt>
                    <dd class="sm:col-span-2"><x-email-address :address="$account->email" /></dd>

                    <dt class="font-medium text-muted">Rôle</dt>
                    <dd class="sm:col-span-2">{{ $account->role === \App\Enums\UserRole::Admin ? 'Administrateur' : 'Utilisateur' }}</dd>

                    <dt class="font-medium text-muted">Email validé</dt>
                    <dd class="tabular-nums sm:col-span-2">
                        @if ($account->email_verified_at !== null)
                            le <time datetime="{{ $account->email_verified_at->toIso8601String() }}">{{ $account->email_verified_at->timezone($timezone)->format('d/m/Y à H:i') }}</time>
                        @else
                            Non
                        @endif
                    </dd>

                    <dt class="font-medium text-muted">Inscription</dt>
                    <dd class="tabular-nums sm:col-span-2">
                        le <time datetime="{{ $account->created_at?->toIso8601String() }}">{{ $account->created_at?->timezone($timezone)->format('d/m/Y à H:i') }}</time>
                    </dd>

                    <dt class="font-medium text-muted">Documents</dt>
                    <dd class="sm:col-span-2">
                        <span class="tabular-nums">{{ \App\Support\NumberFormat::integer($account->documents_count) }}</span>
                        @if ($account->documents_count > 0)
                            · <a href="{{ route('admin.documents.index', ['proprietaire' => $account->id]) }}" class="link link-tap">voir ses documents</a>
                        @endif
                    </dd>

                    <dt class="font-medium text-muted">Requêtes achetées</dt>
                    <dd class="tabular-nums sm:col-span-2">{{ \App\Support\NumberFormat::integer($account->credits_balance) }}</dd>

                    <dt class="font-medium text-muted">Requêtes offertes</dt>
                    <dd class="tabular-nums sm:col-span-2">{{ \App\Support\NumberFormat::integer($account->free_requests_left) }}</dd>

                    <dt class="font-medium text-muted">Abonnement</dt>
                    <dd class="sm:col-span-2">
                        @if ($subscription === null)
                            Aucun
                        @elseif ($subscription->status === \App\Enums\SubscriptionStatus::Cancelled)
                            Résilié, utilisable jusqu’au {{ \App\Support\SubscriptionPeriod::lastDay($subscription->current_period_ends_at)->timezone($timezone)->format('d/m/Y') }} inclus
                            · <span class="tabular-nums">{{ \App\Support\NumberFormat::integer($subscription->requests_left) }} {{ $subscription->requests_left > 1 ? 'requêtes restantes' : 'requête restante' }} sur {{ \App\Support\NumberFormat::integer($subscription->requests_per_period) }}</span>
                        @else
                            Actif, prochain renouvellement le {{ $subscription->current_period_ends_at->timezone($timezone)->format('d/m/Y') }}
                            · <span class="tabular-nums">{{ \App\Support\NumberFormat::integer($subscription->requests_left) }} {{ $subscription->requests_left > 1 ? 'requêtes restantes' : 'requête restante' }} sur {{ \App\Support\NumberFormat::integer($subscription->requests_per_period) }}</span>
                        @endif
                    </dd>

                    <dt class="font-medium text-muted">Achats</dt>
                    <dd class="sm:col-span-2">
                        <span class="tabular-nums">{{ \App\Support\NumberFormat::integer($account->purchases_count) }}</span>
                        @if ($account->purchases_count > 0)
                            · <a href="{{ route('admin.purchases.index', ['compte' => $account->id]) }}" class="link link-tap">voir ses achats</a>
                        @endif
                    </dd>
                </dl>
            </x-card>

            <x-card aria-labelledby="account-logs-title">
                <div class="flex flex-wrap items-baseline justify-between gap-2">
                    <h2 id="account-logs-title" class="text-lg font-semibold text-ink">Dernières actions</h2>
                    <a href="{{ route('admin.activity.index', ['compte' => $account->id]) }}" class="link link-tap text-sm">Tout le journal de ce compte</a>
                </div>

                @if ($recentLogs->isEmpty())
                    <p class="mt-3 text-sm text-muted">Aucune action enregistrée pour ce compte.</p>
                @else
                    <ul class="mt-3 divide-y divide-line text-sm">
                        @foreach ($recentLogs as $log)
                            <li wire:key="log-{{ $log->id }}" class="flex flex-col gap-0.5 py-2 sm:flex-row sm:items-baseline sm:justify-between sm:gap-4">
                                <span class="text-ink">{{ $log->action->label() }}</span>
                                <span class="shrink-0 text-xs tabular-nums text-muted">
                                    <time datetime="{{ $log->created_at?->toIso8601String() }}">{{ $log->created_at?->timezone($timezone)->format('d/m/Y à H:i') }}</time>
                                    @if ($log->ip_address !== null) · {{ $log->ip_address }} @endif
                                </span>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </x-card>
        </div>

        <div class="space-y-6 lg:self-start">
            @if ($isOwnAccount)
                <x-alert type="info">
                    C’est votre propre compte : pour ne pas vous bloquer vous-même, l’administration ne permet ni de le désactiver ni de le supprimer.
                    Pour modifier vos informations ou supprimer ce compte, passez par votre <a href="{{ route('profile') }}" class="link">page Profil</a>.
                </x-alert>
            @endif

            @can('deactivate', $account)
                <x-card title="Désactiver le compte" heading-id="deactivate-title">
                    <p class="mt-2 text-sm text-muted">Le titulaire est déconnecté de toutes ses sessions et ne peut plus se connecter. Ses documents sont gardés.</p>

                    <x-confirm-modal id="deactivate-confirmation" title="Désactiver ce compte ?">
                        <x-slot:trigger>
                            <x-button variant="secondary" x-on:click="show()" aria-haspopup="dialog" aria-controls="deactivate-confirmation" class="mt-4 w-full">
                                Désactiver ce compte
                            </x-button>
                        </x-slot:trigger>

                        <p class="text-sm text-muted">« {{ $account->name }} » sera déconnecté partout et ne pourra plus se connecter tant que le compte n’est pas réactivé.</p>

                        <x-slot:actions>
                            <x-button variant="secondary" x-on:click="cancel()">Annuler</x-button>
                            <x-button variant="danger" wire:click="deactivate" x-on:click="cancel()" wire:loading.attr="disabled">Oui, désactiver</x-button>
                        </x-slot:actions>
                    </x-confirm-modal>
                </x-card>
            @endcan

            @can('reactivate', $account)
                <x-card title="Réactiver le compte" heading-id="reactivate-title">
                    <p class="mt-2 text-sm text-muted">Le titulaire pourra de nouveau se connecter avec son mot de passe.</p>
                    <x-button wire:click="reactivate" wire:loading.attr="disabled" class="mt-4 w-full">Réactiver ce compte</x-button>
                </x-card>
            @endcan

            @can('delete', $account)
                <x-card title="Supprimer le compte" heading-id="delete-account-title" tone="danger">
                    <p class="mt-2 text-sm text-muted">Le compte, ses documents et leurs fichiers sont supprimés définitivement. Le journal d’activité est gardé, sans lien vers le compte.</p>

                    <x-confirm-modal id="delete-account-confirmation" title="Supprimer définitivement ce compte ?"
                                     :controller="'adminDeleteAccount('.($errors->has('confirmationEmail') ? 'true' : 'false').')'"
                                     x-on:admin-delete-refused.window="focusField()">
                        <x-slot:trigger>
                            <x-button variant="danger" x-on:click="show()" aria-haspopup="dialog" aria-controls="delete-account-confirmation" class="mt-4 w-full">
                                <x-icon name="trash" />
                                Supprimer ce compte
                            </x-button>
                        </x-slot:trigger>

                        <form wire:submit="deleteAccount" x-data="focusFirstInvalid" x-on:submit="watchSubmit" class="space-y-5" novalidate>
                            <p class="text-sm text-muted">Pour confirmer, recopiez l’adresse email du compte : <strong class="text-ink"><x-email-address :address="$account->email" /></strong></p>

                            <x-field for="confirmation_email" label="Adresse email du compte" error="confirmationEmail">
                                <x-input type="email" wire:model="confirmationEmail" autocomplete="off" required x-ref="confirmationField" />
                            </x-field>

                            <div class="flex flex-col-reverse gap-3 sm:flex-row sm:justify-end">
                                <x-button variant="secondary" x-on:click="cancel()">Annuler</x-button>
                                <x-button type="submit" variant="danger" wire:loading.attr="disabled">
                                    <span wire:loading.remove wire:target="deleteAccount">Supprimer définitivement</span>
                                    <span wire:loading wire:target="deleteAccount">Suppression…</span>
                                </x-button>
                            </div>
                        </form>
                    </x-confirm-modal>
                </x-card>
            @endcan

        </div>
    </div>
</div>
