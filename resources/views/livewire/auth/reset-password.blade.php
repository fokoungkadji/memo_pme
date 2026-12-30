<div>
    <h1 class="text-xl font-semibold tracking-tight">Choisir un nouveau mot de passe</h1>

    @if ($linkProblem !== null)
        <x-alert type="warning" class="mt-4">{{ $linkProblem }}</x-alert>
        <x-button :href="route('password.request')" class="mt-6 w-full">Demander un nouveau lien</x-button>
    @else
        <p class="mt-1 text-sm text-muted">Ce lien ne sert qu’une fois. Vos autres appareils seront déconnectés.</p>

        <form wire:submit="resetPassword" x-data="focusFirstInvalid" x-on:submit="watchSubmit" class="mt-6 space-y-5" novalidate>
            <x-field for="email" label="Adresse email" error="email">
                <x-input type="email" wire:model="email" autocomplete="username" required maxlength="{{ \App\Models\User::EMAIL_MAX_LENGTH }}" />
            </x-field>

            <x-password-fields label="Nouveau mot de passe" confirmation-label="Confirmer le nouveau mot de passe" />

            <x-button type="submit" wire:loading.attr="disabled" class="w-full">
                <span wire:loading.remove wire:target="resetPassword">Réinitialiser le mot de passe</span>
                <span wire:loading wire:target="resetPassword">Enregistrement…</span>
            </x-button>
        </form>
    @endif
</div>
