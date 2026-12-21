<div x-data="{ open: @js($errors->isNotEmpty()) }" class="mt-2">
    <p class="text-sm text-slate-600">
        Cette action est définitive : votre compte, vos documents et vos conversations seront supprimés.
    </p>

    <button type="button" x-show="! open" x-on:click="open = true" aria-controls="delete-form"
            class="mt-4 w-full rounded-md border border-red-300 px-4 py-2.5 text-sm font-semibold text-red-700 hover:bg-red-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-red-500 sm:w-auto">
        Supprimer mon compte
    </button>

    <form id="delete-form" wire:submit="delete" x-show="open" x-cloak class="mt-4 space-y-4" novalidate>
        <div>
            <label for="delete_password" class="block text-sm font-medium">Saisissez votre mot de passe pour confirmer</label>
            <input id="delete_password" type="password" wire:model="password" autocomplete="current-password" required
                   @error('password') aria-invalid="true" aria-describedby="delete_password-error" @enderror
                   class="mt-1 block w-full rounded-md border border-slate-300 px-3 py-2 text-base shadow-sm focus:border-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-500/30">
            @error('password')
                <p id="delete_password-error" role="alert" class="mt-1 text-sm text-red-700">{{ $message }}</p>
            @enderror
        </div>

        <div class="flex flex-col gap-3 sm:flex-row">
            <button type="submit" wire:loading.attr="disabled"
                    class="w-full rounded-md bg-red-700 px-4 py-2.5 text-sm font-semibold text-white shadow-sm hover:bg-red-800 focus:outline-none focus-visible:ring-2 focus-visible:ring-red-500 focus-visible:ring-offset-2 disabled:opacity-60 sm:w-auto">
                <span wire:loading.remove wire:target="delete">Supprimer définitivement mon compte</span>
                <span wire:loading wire:target="delete">Suppression…</span>
            </button>
            <button type="button" x-on:click="open = false; $wire.set('password', '')"
                    class="w-full rounded-md border border-slate-300 px-4 py-2.5 text-sm font-medium text-slate-700 hover:bg-slate-100 focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500 sm:w-auto">
                Annuler
            </button>
        </div>
    </form>
</div>
