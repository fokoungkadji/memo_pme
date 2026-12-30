<form wire:submit="save" x-data="focusFirstInvalid" x-on:submit="watchSubmit" class="mt-4 space-y-5" novalidate>
    <x-field for="current_password" label="Mot de passe actuel" error="current_password">
        <x-input type="password" wire:model="current_password" autocomplete="current-password" required />
    </x-field>

    <x-password-fields label="Nouveau mot de passe" confirmation-label="Confirmer le nouveau mot de passe" />

    @if ($saved)
        <x-focus-notice><x-alert type="success">{{ __('profile.password_changed') }} {{ __('profile.other_devices_logged_out') }}
            @if ($revokedTokens > 0)
                {{ trans_choice('profile.api_tokens_revoked', $revokedTokens) }}
            @endif</x-alert></x-focus-notice>
    @endif

    <x-button type="submit" wire:loading.attr="disabled" class="w-full sm:w-auto">
        <span wire:loading.remove wire:target="save">Changer le mot de passe</span>
        <span wire:loading wire:target="save">Modification…</span>
    </x-button>
</form>
