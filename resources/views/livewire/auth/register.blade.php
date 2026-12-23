<div>
    <h1 class="text-xl font-semibold tracking-tight">Créer un compte</h1>
    <p class="mt-1 text-sm text-muted">
        Déjà inscrit ?
        <a href="{{ route('login') }}" class="link" wire:navigate>Se connecter</a>
    </p>

    <form wire:submit="register" class="mt-6 space-y-5" novalidate>
        <x-field for="name" label="Nom" error="name">
            <x-input type="text" wire:model="name" autocomplete="name" autofocus required maxlength="255" />
        </x-field>

        <x-field for="email" label="Adresse email" error="email">
            <x-input type="email" wire:model="email" autocomplete="email" required maxlength="{{ \App\Models\User::EMAIL_MAX_LENGTH }}" />
        </x-field>

        <x-password-fields />

        <x-button type="submit" wire:loading.attr="disabled" class="w-full">
            <span wire:loading.remove wire:target="register">Créer mon compte</span>
            <span wire:loading wire:target="register">Création…</span>
        </x-button>
    </form>
</div>
