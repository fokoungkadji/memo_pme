<div>
    <h1 class="text-xl font-semibold">Choisir un nouveau mot de passe</h1>

    @if ($linkProblem !== null)
        <div role="alert" class="mt-4 rounded-md bg-amber-50 px-3 py-2 text-sm text-amber-900">{{ $linkProblem }}</div>
        <a href="{{ route('password.request') }}"
           class="mt-6 block w-full rounded-md bg-indigo-600 px-4 py-2.5 text-center text-sm font-semibold text-white shadow-sm hover:bg-indigo-700 focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500 focus-visible:ring-offset-2">
            Demander un nouveau lien
        </a>
    @else
        <p class="mt-1 text-sm text-slate-600">Ce lien ne sert qu’une fois. Vos autres appareils seront déconnectés.</p>

        <form wire:submit="resetPassword" class="mt-6 space-y-5" novalidate>
            <div>
                <label for="email" class="block text-sm font-medium">Adresse email</label>
                <input id="email" type="email" wire:model="email" autocomplete="username" required
                       @error('email') aria-invalid="true" aria-describedby="email-error" @enderror
                       class="mt-1 block w-full rounded-md border border-slate-300 px-3 py-2 text-base shadow-sm focus:border-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-500/30">
                @error('email')
                    <p id="email-error" role="alert" class="mt-1 text-sm text-red-700">{{ $message }}</p>
                @enderror
            </div>

            <x-password-fields />

            <button type="submit" wire:loading.attr="disabled"
                    class="w-full rounded-md bg-indigo-600 px-4 py-2.5 text-sm font-semibold text-white shadow-sm hover:bg-indigo-700 focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500 focus-visible:ring-offset-2 disabled:opacity-60">
                <span wire:loading.remove wire:target="resetPassword">Réinitialiser le mot de passe</span>
                <span wire:loading wire:target="resetPassword">Enregistrement…</span>
            </button>
        </form>
    @endif
</div>
