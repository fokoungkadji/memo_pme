<div>
    <h1 class="text-xl font-semibold tracking-tight">Vérifiez votre boîte mail</h1>

    @if (session('status'))
        <x-alert type="success" class="mt-4">{{ session('status') }}</x-alert>
    @endif

    @if ($linkWasRefused)
        <x-alert type="warning" class="mt-4">{{ __('auth.verification_link_refused') }}</x-alert>
    @endif
    <p class="mt-2 text-sm leading-relaxed text-muted">
        Nous avons envoyé un lien de validation à <strong class="break-words font-semibold text-ink">{{ $email }}</strong>.
        Cliquez dessus pour activer votre compte. Le lien est valable {{ config('auth.verification.expire', 60) }} minutes.
    </p>
    <p class="mt-2 text-sm leading-relaxed text-muted">Vous ne le trouvez pas ? Regardez dans vos courriers indésirables, ou demandez un nouvel email.</p>

    @if ($resent)
        <x-focus-notice class="mt-4"><x-alert type="success">{{ __('auth.verification_resent') }}</x-alert></x-focus-notice>
    @endif

    @error('resend')
        <x-focus-notice class="mt-4"><x-alert type="error">{{ $message }}</x-alert></x-focus-notice>
    @enderror

    <x-button wire:click="resend" wire:loading.attr="disabled" class="mt-6 w-full">
        <span wire:loading.remove wire:target="resend">Renvoyer l’email de validation</span>
        <span wire:loading wire:target="resend">Envoi…</span>
    </x-button>

    <p class="mt-4 text-sm text-muted">
        Mauvaise adresse ? <a href="{{ route('profile') }}" class="link link-tap">Modifier mon profil</a>
    </p>

    <form method="POST" action="{{ route('logout') }}" class="mt-4">
        @csrf
        <button type="submit" class="inline-flex min-h-11 items-center rounded-md lg:min-h-0 text-sm font-medium text-ink-soft underline underline-offset-2 hover:text-accent hover:decoration-2">Se déconnecter</button>
    </form>
</div>
