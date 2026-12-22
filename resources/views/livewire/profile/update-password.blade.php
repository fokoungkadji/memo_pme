<form wire:submit="save" class="mt-4 space-y-5" novalidate>
    <x-field for="current_password" label="Mot de passe actuel" error="current_password">
        <x-input type="password" wire:model="current_password" autocomplete="current-password" required />
    </x-field>

    <x-password-fields />

    @if ($saved)
        <x-alert type="success">{{ __('profile.password_changed') }} Vos autres appareils ont été déconnectés.</x-alert>
    @endif

    <x-button type="submit" wire:loading.attr="disabled" class="w-full sm:w-auto">
        <span wire:loading.remove wire:target="save">Changer le mot de passe</span>
        <span wire:loading wire:target="save">Modification…</span>
    </x-button>
</form>
