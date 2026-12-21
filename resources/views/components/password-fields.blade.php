{{-- Logique de l'indicateur : Alpine.data('passwordFields') dans resources/js/app.js (la CSP interdit le JavaScript dans les attributs). --}}
<div x-data="passwordFields($wire.$entangle('password'), $wire.$entangle('password_confirmation'), {{ \App\Livewire\Auth\Register::MIN_LENGTH }})"
     class="space-y-5">
    <div>
        <label for="password" class="block text-sm font-medium">Mot de passe</label>
        {{-- aria-invalid et la référence à l'erreur suivent la visibilité de l'erreur : syncAria() dans resources/js/app.js. --}}
        <input id="password" type="password" x-model="password" x-on:input="markEdited()" autocomplete="new-password" required
               x-ref="password" x-effect="syncAria"
               @error('password') aria-describedby="password-help password-strength password-error" aria-invalid="true" @else aria-describedby="password-help password-strength" @enderror
               class="mt-1 block w-full rounded-md border border-slate-300 px-3 py-2 text-base shadow-sm focus:border-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-500/30">
        <p id="password-help" class="mt-1 text-xs text-slate-500">{{ \App\Livewire\Auth\Register::MIN_LENGTH }} caractères minimum, avec au moins une majuscule, une minuscule et un chiffre.</p>
        @error('password')
            {{-- Erreur du dernier envoi : visible tant que l'utilisateur n'a pas retapé le mot de passe depuis la dernière réponse du serveur, puis masquée dès qu'il est valide (sauf confirmation qui ne correspond pas). --}}
            <p id="password-error" role="alert" class="mt-1 text-sm text-red-700" x-cloak
               x-show="showServerError">{{ $message }}</p>
        @enderror

        <div id="password-strength" class="mt-3" x-show="! isEmpty" x-cloak>
            <div class="flex items-center justify-between text-xs">
                <span class="font-medium text-slate-700">Force du mot de passe</span>
                <span class="font-semibold" aria-live="polite" x-text="levelLabel"></span>
            </div>
            <div class="mt-1 grid grid-cols-5 gap-1" aria-hidden="true">
                <template x-for="step in 5" :key="step">
                    <div class="h-1.5 rounded-full transition-colors" :class="stepClass(step)"></div>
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
        <input id="password_confirmation" type="password" x-model="confirmation" x-on:input="markEdited()" autocomplete="new-password" required
               aria-describedby="confirmation-status"
               class="mt-1 block w-full rounded-md border border-slate-300 px-3 py-2 text-base shadow-sm focus:border-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-500/30">
        <p id="confirmation-status" class="mt-1 text-xs" aria-live="polite"
           x-show="hasConfirmation" x-cloak
           :class="matches ? 'text-emerald-700' : 'text-red-700'"
           x-text="confirmationMessage"></p>
    </div>
</div>
