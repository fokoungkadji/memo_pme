<form wire:submit="save" class="mt-4 space-y-5" novalidate>
    <div>
        <label for="profile_name" class="block text-sm font-medium">Nom</label>
        <input id="profile_name" type="text" wire:model="name" autocomplete="name" required maxlength="255"
               @error('name') aria-invalid="true" aria-describedby="profile_name-error" @enderror
               class="mt-1 block w-full rounded-md border border-slate-300 px-3 py-2 text-base shadow-sm focus:border-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-500/30">
        @error('name')
            <p id="profile_name-error" role="alert" class="mt-1 text-sm text-red-700">{{ $message }}</p>
        @enderror
    </div>

    <div>
        <label for="profile_email" class="block text-sm font-medium">Adresse email</label>
        <input id="profile_email" type="email" wire:model="email" autocomplete="email" required maxlength="255"
               @error('email') aria-invalid="true" aria-describedby="profile_email-error" @enderror
               class="mt-1 block w-full rounded-md border border-slate-300 px-3 py-2 text-base shadow-sm focus:border-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-500/30">
        @error('email')
            <p id="profile_email-error" role="alert" class="mt-1 text-sm text-red-700">{{ $message }}</p>
        @enderror
    </div>

    <div>
        <label for="profile_current_password" class="block text-sm font-medium">Mot de passe actuel</label>
        <input id="profile_current_password" type="password" wire:model="current_password" autocomplete="current-password"
               aria-describedby="profile_current_password-help @error('current_password') profile_current_password-error @enderror"
               @error('current_password') aria-invalid="true" @enderror
               class="mt-1 block w-full rounded-md border border-slate-300 px-3 py-2 text-base shadow-sm focus:border-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-500/30">
        <p id="profile_current_password-help" class="mt-1 text-xs text-slate-500">Nécessaire seulement si vous changez l’adresse email. Vos autres appareils seront alors déconnectés.</p>
        @error('current_password')
            <p id="profile_current_password-error" role="alert" class="mt-1 text-sm text-red-700">{{ $message }}</p>
        @enderror
    </div>

    @unless ($emailIsVerified)
        <div role="status" class="rounded-md bg-amber-50 px-3 py-2 text-sm text-amber-900">
            @if ($verificationOutcome === \App\Enums\VerificationEmailOutcome::Sent)
                {{ __('profile.verification_sent') }}
            @elseif ($verificationOutcome === \App\Enums\VerificationEmailOutcome::Throttled)
                {{ trans_choice('profile.verification_throttled', $verificationRetryMinutes ?? 1) }}
            @elseif ($verificationOutcome === \App\Enums\VerificationEmailOutcome::Failed)
                {{ __('profile.verification_failed') }}
            @else
                {{ __('profile.verification_pending') }}
            @endif
            Tant qu’elle ne l’est pas, l’application reste fermée.
            <a href="{{ route('verification.notice') }}" class="font-medium underline">Renvoyer l’email</a>
        </div>
    @endunless

    @if ($saved)
        <p role="status" class="rounded-md bg-emerald-50 px-3 py-2 text-sm text-emerald-800">{{ __('profile.saved') }}</p>
    @endif

    <button type="submit" wire:loading.attr="disabled"
            class="w-full rounded-md bg-indigo-600 px-4 py-2.5 text-sm font-semibold text-white shadow-sm hover:bg-indigo-700 focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500 focus-visible:ring-offset-2 disabled:opacity-60 sm:w-auto">
        <span wire:loading.remove wire:target="save">Enregistrer</span>
        <span wire:loading wire:target="save">Enregistrement…</span>
    </button>
</form>
