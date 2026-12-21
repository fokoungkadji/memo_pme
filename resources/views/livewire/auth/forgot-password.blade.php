<div>
    <h1 class="text-xl font-semibold">Mot de passe oublié</h1>
    <p class="mt-1 text-sm text-slate-600">
        Indiquez l’adresse email de votre compte : nous vous enverrons un lien pour choisir un nouveau mot de passe.
    </p>

    @if ($sent)
        <div role="status" class="mt-4 rounded-md bg-emerald-50 px-3 py-2 text-sm text-emerald-800">{{ __('passwords.sent_generic') }}</div>
    @endif

    <form wire:submit="sendLink" class="mt-6 space-y-5" novalidate>
        <div>
            <label for="email" class="block text-sm font-medium">Adresse email</label>
            <input id="email" type="email" wire:model="email" autocomplete="email" autofocus required
                   @error('email') aria-invalid="true" aria-describedby="email-error" @enderror
                   class="mt-1 block w-full rounded-md border border-slate-300 px-3 py-2 text-base shadow-sm focus:border-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-500/30">
            @error('email')
                <p id="email-error" role="alert" class="mt-1 text-sm text-red-700">{{ $message }}</p>
            @enderror
        </div>

        <button type="submit" wire:loading.attr="disabled"
                class="w-full rounded-md bg-indigo-600 px-4 py-2.5 text-sm font-semibold text-white shadow-sm hover:bg-indigo-700 focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500 focus-visible:ring-offset-2 disabled:opacity-60">
            <span wire:loading.remove wire:target="sendLink">Envoyer le lien</span>
            <span wire:loading wire:target="sendLink">Envoi…</span>
        </button>
    </form>

    <p class="mt-4 text-sm text-slate-600">
        <a href="{{ route('login') }}" class="font-medium text-indigo-700 hover:underline" wire:navigate>Retour à la connexion</a>
    </p>
</div>
