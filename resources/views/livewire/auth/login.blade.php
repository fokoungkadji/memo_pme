<div>
    <h1 class="text-xl font-semibold tracking-tight">Se connecter</h1>
    <p class="mt-1 text-sm text-muted">
        Pas encore de compte ?
        <a href="{{ route('register') }}" class="link link-tap" wire:navigate>Créer un compte</a>
    </p>

    @if ($sessionExpired)
        <x-alert type="warning" class="mt-4">{{ __('auth.session_expired') }}</x-alert>
    @endif

    @if (session('status'))
        <x-alert type="success" class="mt-4">{{ session('status') }}</x-alert>
    @endif

    @if (session('error'))
        <x-alert type="error" class="mt-4">{{ session('error') }}</x-alert>
    @endif

    <form wire:submit="login" x-data="focusFirstInvalid" x-on:submit="watchSubmit" class="mt-6 space-y-5" novalidate>
        <x-field for="email" label="Adresse email" error="email">
            <x-input type="email" wire:model="email" autocomplete="username" required maxlength="{{ \App\Models\User::EMAIL_MAX_LENGTH }}" />
        </x-field>

        <x-field for="password" label="Mot de passe" error="password">
            <x-input type="password" wire:model="password" autocomplete="current-password" required />
        </x-field>

        <div class="flex flex-wrap items-center justify-between gap-2">
            <label class="flex min-h-11 items-center gap-2 text-sm text-ink lg:min-h-0">
                <input type="checkbox" wire:model="remember" class="size-4 shrink-0 rounded border-line-strong accent-accent">
                Rester connecté
            </label>
            <a href="{{ route('password.request') }}" class="link link-tap text-sm" wire:navigate>Mot de passe oublié ?</a>
        </div>

        <x-button type="submit" wire:loading.attr="disabled" class="w-full">
            <span wire:loading.remove wire:target="login">Se connecter</span>
            <span wire:loading wire:target="login">Connexion…</span>
        </x-button>
    </form>
</div>
