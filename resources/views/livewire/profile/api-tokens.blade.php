<div class="mt-1 space-y-6">
    <p class="text-sm text-muted">
        Un jeton permet à un script ou à un logiciel d’utiliser l’API REST de Mémo_PME à votre place,
        avec seulement les droits que vous choisissez. Gardez-le secret comme un mot de passe.
        <a href="https://github.com/fokoungkadji/memo_pme/blob/main/docs/api.md" rel="noopener" class="link">Lire la documentation de l’API</a>.
    </p>

    @if ($revokedTokenName !== null)
        <x-focus-notice><x-alert type="success">Le jeton « {{ $revokedTokenName }} » a été révoqué.</x-alert></x-focus-notice>
    @endif

    @if ($plainTextToken !== null)
        <div x-data="focusOnShow" tabindex="-1" class="space-y-3 rounded-card border border-line p-4">
            <x-alert type="warning">Copiez ce jeton maintenant : il ne sera plus jamais affiché. Si vous le perdez, révoquez-le et créez-en un autre.</x-alert>

            <div x-data="copyToken" class="flex flex-col gap-2 sm:flex-row sm:items-center">
                <label for="new-api-token" class="sr-only">Nouveau jeton d’accès</label>
                <input id="new-api-token" x-ref="token" type="text" readonly value="{{ $plainTextToken }}"
                       x-on:focus="selectToken()" class="form-control min-w-0 flex-1 font-mono text-xs" spellcheck="false" autocomplete="off">
                <x-button variant="secondary" size="sm" x-on:click="copy()">
                    <span x-text="label">Copier</span>
                </x-button>
                <p class="sr-only" aria-live="polite" x-text="status"></p>
            </div>

            <x-button variant="secondary" size="sm" wire:click="dismissToken">J’ai copié le jeton</x-button>
        </div>
    @endif

    @if ($canCreate)
        @php($abilitiesError = $errors->first('abilities') ?: $errors->first('abilities.*'))

        <form wire:submit="create" x-data="focusFirstInvalid" x-on:submit="watchSubmit" class="space-y-5" novalidate>
            <x-field for="api_token_name" label="Nom du jeton" error="tokenName" help="Pour le reconnaître plus tard, par exemple « Script de sauvegarde ».">
                <x-input type="text" wire:model="tokenName" maxlength="{{ config('api.token_name_max_length') }}" required />
            </x-field>

            <fieldset @if (filled($abilitiesError)) aria-describedby="api_token_abilities-error" @endif>
                <legend class="block text-sm font-medium text-ink">Droits du jeton</legend>
                <div class="mt-2 space-y-2">
                    @foreach ($abilityOptions as $ability)
                        <label wire:key="ability-{{ $ability->value }}" class="flex min-h-11 items-center gap-2 text-sm text-ink lg:min-h-0 lg:items-start">
                            <input type="checkbox" wire:model="abilities" value="{{ $ability->value }}" @if (filled($abilitiesError)) aria-invalid="true" @endif class="size-4 shrink-0 rounded border-line-strong accent-accent lg:mt-0.5">
                            <span>{{ $ability->label() }}</span>
                        </label>
                    @endforeach
                </div>
                @if (filled($abilitiesError))
                    <p id="api_token_abilities-error" role="alert" class="mt-1 flex items-start gap-1.5 text-sm text-danger">
                        <x-icon name="exclamation-circle" size="size-4 mt-0.5" />
                        <span>{{ $abilitiesError }}</span>
                    </p>
                @endif
            </fieldset>

            <x-field for="api_token_lifetime" label="Durée de validité" error="lifetime">
                <x-input as="select" wire:model="lifetime">
                    @foreach ($lifetimeOptions as $option)
                        <option value="{{ $option->value }}">{{ $option->label() }}</option>
                    @endforeach
                </x-input>
            </x-field>

            <x-field for="api_token_password" label="Mot de passe actuel" error="current_password" help="Demandé pour confirmer que c’est bien vous.">
                <x-input type="password" wire:model="current_password" autocomplete="current-password" required />
            </x-field>

            <x-button type="submit" wire:loading.attr="disabled" class="w-full sm:w-auto">
                <span wire:loading.remove wire:target="create">Créer le jeton</span>
                <span wire:loading wire:target="create">Création…</span>
            </x-button>
        </form>
    @else
        <x-alert type="info">Validez votre adresse email pour créer un jeton d’accès à l’API.</x-alert>
    @endif

    <div>
        <h3 class="text-sm font-semibold text-ink">Mes jetons ({{ $tokens->count() }} sur {{ $maxTokens }})</h3>

        @if ($tokens->isEmpty())
            <p class="mt-2 text-sm text-muted">Aucun jeton pour l’instant.</p>
        @else
            <ul class="mt-3 divide-y divide-line rounded-card border border-line">
                @foreach ($tokens as $token)
                    @php($isExpired = $token->expires_at?->isPast() === true)
                    <li wire:key="api-token-{{ $token->id }}" class="flex flex-col gap-3 p-4 sm:flex-row sm:items-start sm:justify-between">
                        <div class="min-w-0 space-y-1">
                            <p class="flex flex-wrap items-center gap-2 font-medium text-ink">
                                <span class="break-words">{{ $token->name }}</span>
                                @if ($isExpired)
                                    <x-badge tone="danger">Expiré</x-badge>
                                @endif
                            </p>
                            <p class="text-sm text-muted">
                                Droits :
                                {{ collect($token->abilities)->map(fn (string $value): string => \App\Enums\ApiAbility::tryFrom($value)?->label() ?? $value)->implode(', ') }}
                            </p>
                            <p class="text-xs text-muted">
                                Dernière utilisation :
                                {{ $token->last_used_at?->timezone($displayTimezone)->format('d/m/Y à H:i') ?? 'jamais' }}
                                ·
                                @if ($token->expires_at === null)
                                    Sans expiration
                                @else
                                    {{ $isExpired ? 'Expiré le' : 'Expire le' }}
                                    {{ $token->expires_at->timezone($displayTimezone)->format('d/m/Y à H:i') }}
                                @endif
                            </p>
                        </div>

                        <x-confirm-modal id="revoke-api-token-{{ $token->id }}" title="Révoquer ce jeton ?" class="shrink-0">
                            <x-slot:trigger>
                                <x-button variant="secondary" size="sm" x-on:click="show()" aria-haspopup="dialog" aria-controls="revoke-api-token-{{ $token->id }}" class="w-full sm:w-auto">
                                    Révoquer
                                    <span class="sr-only">le jeton « {{ $token->name }} »</span>
                                </x-button>
                            </x-slot:trigger>

                            <p class="text-sm text-muted">Le jeton « {{ $token->name }} » cessera de fonctionner immédiatement : les scripts qui l’utilisent recevront une erreur 401.</p>

                            <x-slot:actions>
                                <x-button variant="secondary" x-on:click="cancel()">Annuler</x-button>
                                <x-button variant="danger" wire:click="revoke({{ $token->id }})" wire:loading.attr="disabled">Révoquer le jeton</x-button>
                            </x-slot:actions>
                        </x-confirm-modal>
                    </li>
                @endforeach
            </ul>
        @endif
    </div>
</div>
