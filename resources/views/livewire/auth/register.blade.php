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

        <div x-data="{
                password: $wire.$entangle('password'),
                confirmation: $wire.$entangle('password_confirmation'),
                minLength: @js(\App\Livewire\Auth\Register::MIN_LENGTH),
                levels: ['Très faible', 'Faible', 'Moyen', 'Fort', 'Très fort'],
                colors: ['bg-red-500', 'bg-orange-500', 'bg-yellow-500', 'bg-lime-500', 'bg-emerald-600'],
                get checks() {
                    const value = this.password ?? ''
                    return [
                        { label: this.minLength + ' caractères minimum', ok: value.length >= this.minLength },
                        { label: 'Une majuscule', ok: /\p{Lu}/u.test(value) },
                        { label: 'Une minuscule', ok: /\p{Ll}/u.test(value) },
                        { label: 'Un chiffre', ok: /\p{N}/u.test(value) },
                    ]
                },
                get isEmpty() { return (this.password ?? '') === '' },
                get isValid() { return this.checks.every((check) => check.ok) },
                get level() {
                    const value = this.password ?? ''
                    if (value === '') { return -1 }
                    const met = this.checks.filter((check) => check.ok).length
                    if (! this.isValid) { return met >= 3 ? 1 : 0 }
                    const bonus = (/[^\p{L}\p{N}]/u.test(value) ? 1 : 0) + (value.length >= this.minLength + 4 ? 1 : 0)
                    return 2 + bonus
                },
                get matches() { return this.confirmation === this.password },
            }"
             class="space-y-5">
            <div>
                <label for="password" class="block text-sm font-medium">Mot de passe</label>
                <input id="password" type="password" x-model="password" autocomplete="new-password" required
                       aria-describedby="password-help password-strength @error('password') password-error @enderror"
                       @error('password') aria-invalid="true" @enderror
                       class="mt-1 block w-full rounded-md border border-slate-300 px-3 py-2 text-base shadow-sm focus:border-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-500/30">
                <p id="password-help" class="mt-1 text-xs text-slate-500">{{ \App\Livewire\Auth\Register::MIN_LENGTH }} caractères minimum, avec au moins une majuscule, une minuscule et un chiffre.</p>
                @error('password')
                    <p id="password-error" role="alert" class="mt-1 text-sm text-red-700">{{ $message }}</p>
                @enderror

                <div id="password-strength" class="mt-3" x-show="! isEmpty" x-cloak>
                    <div class="flex items-center justify-between text-xs">
                        <span class="font-medium text-slate-700">Force du mot de passe</span>
                        <span class="font-semibold" aria-live="polite" x-text="levels[level] ?? ''"></span>
                    </div>
                    <div class="mt-1 grid grid-cols-5 gap-1" aria-hidden="true">
                        <template x-for="step in 5" :key="step">
                            <div class="h-1.5 rounded-full transition-colors" :class="step <= level + 1 ? colors[level] : 'bg-slate-200'"></div>
                        </template>
                    </div>
                </div>

                <ul class="mt-3 space-y-1 text-xs">
                    <template x-for="check in checks" :key="check.label">
                        <li class="flex items-center gap-2" :class="check.ok ? 'text-emerald-700' : 'text-slate-500'">
                            <span aria-hidden="true" class="w-4 text-center font-bold" x-text="check.ok ? '✓' : '○'"></span>
                            <span x-text="check.label"></span>
                            <span class="sr-only" x-text="check.ok ? '(respecté)' : '(non respecté)'"></span>
                        </li>
                    </template>
                </ul>
            </div>

            <div>
                <label for="password_confirmation" class="block text-sm font-medium">Confirmer le mot de passe</label>
                <input id="password_confirmation" type="password" x-model="confirmation" autocomplete="new-password" required
                       aria-describedby="confirmation-status"
                       class="mt-1 block w-full rounded-md border border-slate-300 px-3 py-2 text-base shadow-sm focus:border-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-500/30">
                <p id="confirmation-status" class="mt-1 text-xs" aria-live="polite"
                   x-show="(confirmation ?? '') !== ''" x-cloak
                   :class="matches ? 'text-emerald-700' : 'text-red-700'"
                   x-text="(confirmation ?? '') === '' ? '' : (matches ? 'Les deux mots de passe sont identiques.' : 'Les deux mots de passe ne sont pas identiques.')"></p>
            </div>
        </div>

        <button type="submit" wire:loading.attr="disabled"
                class="w-full rounded-md bg-indigo-600 px-4 py-2.5 text-sm font-semibold text-white shadow-sm hover:bg-indigo-700 focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500 focus-visible:ring-offset-2 disabled:opacity-60">
            <span wire:loading.remove wire:target="register">Créer mon compte</span>
            <span wire:loading wire:target="register">Création…</span>
        </button>
    </form>
</div>
