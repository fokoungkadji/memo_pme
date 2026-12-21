<div>
    <h1 class="text-xl font-semibold">Créer un compte</h1>
    <p class="mt-1 text-sm text-slate-600">
        Déjà inscrit ?
        <a href="{{ route('login') }}" class="font-medium text-indigo-700 hover:underline" wire:navigate>Se connecter</a>
    </p>

    <form wire:submit="register" class="mt-6 space-y-5" novalidate>
        <div>
            <label for="name" class="block text-sm font-medium">Nom</label>
            <input id="name" type="text" wire:model="name" autocomplete="name" autofocus required maxlength="255"
                   @error('name') aria-invalid="true" aria-describedby="name-error" @enderror
                   class="mt-1 block w-full rounded-md border border-slate-300 px-3 py-2 text-base shadow-sm focus:border-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-500/30">
            @error('name')
                <p id="name-error" role="alert" class="mt-1 text-sm text-red-700">{{ $message }}</p>
            @enderror
        </div>

        <div>
            <label for="email" class="block text-sm font-medium">Adresse email</label>
            <input id="email" type="email" wire:model="email" autocomplete="email" required maxlength="255"
                   @error('email') aria-invalid="true" aria-describedby="email-error" @enderror
                   class="mt-1 block w-full rounded-md border border-slate-300 px-3 py-2 text-base shadow-sm focus:border-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-500/30">
            @error('email')
                <p id="email-error" role="alert" class="mt-1 text-sm text-red-700">{{ $message }}</p>
            @enderror
        </div>

        <x-password-fields />

        <button type="submit" wire:loading.attr="disabled"
                class="w-full rounded-md bg-indigo-600 px-4 py-2.5 text-sm font-semibold text-white shadow-sm hover:bg-indigo-700 focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500 focus-visible:ring-offset-2 disabled:opacity-60">
            <span wire:loading.remove wire:target="register">Créer mon compte</span>
            <span wire:loading wire:target="register">Création…</span>
        </button>
    </form>
</div>
