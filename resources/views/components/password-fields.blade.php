@props(['label' => 'Mot de passe', 'confirmationLabel' => 'Confirmer le mot de passe'])

{{-- Libellés : « Nouveau mot de passe » quand l'utilisateur remplace le sien (profil, réinitialisation). --}}
{{-- Logique de l'indicateur : Alpine.data('passwordFields') dans resources/js/app.js (la CSP interdit le JavaScript dans les attributs). --}}
<div x-data="passwordFields($wire.$entangle('password'), $wire.$entangle('password_confirmation'), {{ \App\Livewire\Auth\Register::MIN_LENGTH }}, {{ \App\Livewire\Auth\Register::MAX_LENGTH }}, {{ \App\Rules\FitsBcryptLimit::MAX_BYTES }})"
     class="space-y-5">
    <div>
        <label for="password" class="block text-sm font-medium text-ink">{{ $label }}</label>
        {{-- aria-invalid et la référence à l'erreur suivent la visibilité de l'erreur : syncAria() dans resources/js/app.js. --}}
        <input id="password" type="password" x-model="password" x-on:input="markEdited()" autocomplete="new-password" required
               x-ref="password" x-effect="syncAria"
               @error('password') aria-describedby="password-help password-too-long password-strength password-error" aria-invalid="true" @else aria-describedby="password-help password-too-long password-strength" @enderror
               class="form-control mt-1">
        <p id="password-help" class="mt-1 text-xs text-muted">Entre {{ \App\Livewire\Auth\Register::MIN_LENGTH }} et {{ \App\Livewire\Auth\Register::MAX_LENGTH }} caractères, avec au moins une majuscule, une minuscule et un chiffre.</p>
        {{-- Avertit avant l'envoi (bcrypt tronquerait un mot de passe plus long) ; le serveur reste l'autorité. --}}
        <p id="password-too-long" class="mt-1 text-xs text-danger" aria-live="polite" x-text="tooLongMessage"></p>
        @error('password')
            {{-- Erreur du dernier envoi : visible tant que l'utilisateur n'a pas retapé le mot de passe depuis la dernière réponse du serveur, puis masquée dès qu'il est valide (sauf confirmation qui ne correspond pas). --}}
            <p id="password-error" role="alert" class="mt-1 flex items-start gap-1.5 text-sm text-danger" x-cloak
               x-show="showServerError">
                <x-icon name="exclamation-circle" size="size-4 mt-0.5" />
                {{-- Toutes les erreurs du champ à la fois (complexité ET confirmation), pas seulement la première. --}}
                <span class="space-y-1">
                    @foreach ($errors->get('password') as $passwordError)
                        <span class="block">{{ $passwordError }}</span>
                    @endforeach
                </span>
            </p>
        @enderror

        <div id="password-strength" class="mt-3" x-show="! isEmpty" x-cloak>
            <div class="flex items-center justify-between text-xs">
                <span class="font-medium text-ink-soft">Force du mot de passe</span>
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
                <li class="flex items-center gap-2" :class="check.ok ? 'text-success' : 'text-muted'">
                    <span aria-hidden="true" class="w-4 text-center font-bold" x-text="check.ok ? '✓' : '○'"></span>
                    <span x-text="check.label"></span>
                    <span class="sr-only" x-text="check.ok ? '(respecté)' : '(non respecté)'"></span>
                </li>
            </template>
        </ul>
    </div>

    <div>
        <label for="password_confirmation" class="block text-sm font-medium text-ink">{{ $confirmationLabel }}</label>
        <input id="password_confirmation" type="password" x-model="confirmation" x-on:input="markEdited()" autocomplete="new-password" required
               aria-describedby="confirmation-status"
               class="form-control mt-1">
        <p id="confirmation-status" class="mt-1 text-xs" aria-live="polite"
           x-show="hasConfirmation" x-cloak
           :class="matches ? 'text-success' : 'text-danger'"
           x-text="confirmationMessage"></p>
    </div>
</div>
