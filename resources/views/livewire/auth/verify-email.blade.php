<div>
    <h1 class="text-xl font-semibold">Vérifiez votre boîte mail</h1>

    @if ($linkWasRefused)
        <div role="alert" class="mt-4 rounded-md bg-amber-50 px-3 py-2 text-sm text-amber-900">{{ __('auth.verification_link_refused') }}</div>
    @endif
    <p class="mt-2 text-sm text-slate-600">
        Nous avons envoyé un lien de validation à <strong class="break-all font-semibold text-slate-900">{{ $email }}</strong>.
        Cliquez dessus pour activer votre compte. Le lien est valable {{ config('auth.verification.expire', 60) }} minutes.
    </p>
    <p class="mt-2 text-sm text-slate-600">Vous ne le trouvez pas ? Regardez dans vos courriers indésirables, ou demandez un nouvel email.</p>

    @if ($resent)
        <div role="status" class="mt-4 rounded-md bg-emerald-50 px-3 py-2 text-sm text-emerald-800">{{ __('auth.verification_resent') }}</div>
    @endif

    @error('resend')
        <div role="alert" class="mt-4 rounded-md bg-red-50 px-3 py-2 text-sm text-red-800">{{ $message }}</div>
    @enderror

    <button type="button" wire:click="resend" wire:loading.attr="disabled"
            class="mt-6 w-full rounded-md bg-indigo-600 px-4 py-2.5 text-sm font-semibold text-white shadow-sm hover:bg-indigo-700 focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500 focus-visible:ring-offset-2 disabled:opacity-60">
        <span wire:loading.remove wire:target="resend">Renvoyer l’email de validation</span>
        <span wire:loading wire:target="resend">Envoi…</span>
    </button>

    <p class="mt-4 text-sm text-slate-600">
        Mauvaise adresse ? <a href="{{ route('profile') }}" class="font-medium text-indigo-700 hover:underline">Modifier mon profil</a>
    </p>

    <form method="POST" action="{{ route('logout') }}" class="mt-4">
        @csrf
        <button type="submit" class="text-sm font-medium text-slate-700 underline hover:text-indigo-700">Se déconnecter</button>
    </form>
</div>
