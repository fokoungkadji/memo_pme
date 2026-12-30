<form wire:submit="save" x-data="focusFirstInvalid" x-on:submit="watchSubmit" class="mt-4 space-y-5" novalidate>
    <x-field for="profile_name" label="Nom" error="name">
        <x-input type="text" wire:model="name" autocomplete="name" required maxlength="255" />
    </x-field>

    <x-field for="profile_email" label="Adresse email" error="email">
        <x-input type="email" wire:model="email" autocomplete="email" required maxlength="{{ \App\Models\User::EMAIL_MAX_LENGTH }}" />
    </x-field>

    <x-field for="profile_current_password" label="Mot de passe actuel" error="current_password"
             help="Nécessaire seulement si vous changez l’adresse email. Vos autres appareils seront alors déconnectés.">
        <x-input type="password" wire:model="current_password" autocomplete="current-password" />
    </x-field>

    @unless ($emailIsVerified)
        <x-alert type="warning" role="status">
            @if ($verificationOutcome === \App\Enums\VerificationEmailOutcome::Sent)
                {{ __('profile.verification_sent') }}
            @elseif ($verificationOutcome === \App\Enums\VerificationEmailOutcome::Throttled)
                {{ trans_choice('profile.verification_throttled', $verificationRetryMinutes ?? 1) }}
            @elseif ($verificationOutcome === \App\Enums\VerificationEmailOutcome::Failed)
                {{ __('profile.verification_failed') }}
            @else
                {{ __('profile.verification_pending') }}
            @endif
            Tant qu’elle ne l’est pas, l’application reste fermée.
            <a href="{{ route('verification.notice') }}" class="font-medium underline underline-offset-2 hover:decoration-2">Renvoyer l’email</a>
        </x-alert>
    @endunless

    @if ($saved)
        <x-focus-notice><x-alert type="success">{{ __('profile.saved') }}</x-alert></x-focus-notice>
    @endif

    <x-button type="submit" wire:loading.attr="disabled" class="w-full sm:w-auto">
        <span wire:loading.remove wire:target="save">Enregistrer</span>
        <span wire:loading wire:target="save">Enregistrement…</span>
    </x-button>
</form>
