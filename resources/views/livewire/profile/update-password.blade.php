<form wire:submit="save" class="mt-4 space-y-5" novalidate>
    <div>
        <label for="current_password" class="block text-sm font-medium">Mot de passe actuel</label>
        <input id="current_password" type="password" wire:model="current_password" autocomplete="current-password" required
               @error('current_password') aria-invalid="true" aria-describedby="current_password-error" @enderror
               class="mt-1 block w-full rounded-md border border-slate-300 px-3 py-2 text-base shadow-sm focus:border-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-500/30">
        @error('current_password')
            <p id="current_password-error" role="alert" class="mt-1 text-sm text-red-700">{{ $message }}</p>
        @enderror
    </div>

    <x-password-fields />

    @if ($saved)
        <p role="status" class="rounded-md bg-emerald-50 px-3 py-2 text-sm text-emerald-800">
            {{ __('profile.password_changed') }} Vos autres appareils ont été déconnectés.
        </p>
    @endif

    <button type="submit" wire:loading.attr="disabled"
            class="w-full rounded-md bg-indigo-600 px-4 py-2.5 text-sm font-semibold text-white shadow-sm hover:bg-indigo-700 focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500 focus-visible:ring-offset-2 disabled:opacity-60 sm:w-auto">
        <span wire:loading.remove wire:target="save">Changer le mot de passe</span>
        <span wire:loading wire:target="save">Modification…</span>
    </button>
</form>
