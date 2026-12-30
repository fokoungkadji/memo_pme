<div>
    <h1 class="text-xl font-semibold tracking-tight">Mot de passe oublié</h1>
    <p class="mt-1 text-sm text-muted">
        Indiquez l’adresse email de votre compte : nous vous enverrons un lien pour choisir un nouveau mot de passe.
    </p>

    @if ($sent)
        <x-focus-notice class="mt-4"><x-alert type="success">{{ __('passwords.sent_generic') }}</x-alert></x-focus-notice>
    @endif

    <form wire:submit="sendLink" x-data="focusFirstInvalid" x-on:submit="watchSubmit" class="mt-6 space-y-5" novalidate>
        <x-field for="email" label="Adresse email" error="email">
            <x-input type="email" wire:model="email" autocomplete="email" required maxlength="{{ \App\Models\User::EMAIL_MAX_LENGTH }}" />
        </x-field>

        <x-button type="submit" wire:loading.attr="disabled" class="w-full">
            <span wire:loading.remove wire:target="sendLink">Envoyer le lien</span>
            <span wire:loading wire:target="sendLink">Envoi…</span>
        </x-button>
    </form>

    <p class="mt-4 text-sm">
        <a href="{{ route('login') }}" class="link link-tap" wire:navigate>Retour à la connexion</a>
    </p>
</div>
