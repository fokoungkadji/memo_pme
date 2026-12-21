<div>
    <h1 class="text-xl font-semibold">Se connecter</h1>
    <p class="mt-1 text-sm text-slate-600">
        Pas encore de compte ?
        <a href="{{ route('register') }}" class="font-medium text-indigo-700 hover:underline" wire:navigate>Créer un compte</a>
    </p>

    @if (session('status'))
        <div role="status" class="mt-4 rounded-md bg-emerald-50 px-3 py-2 text-sm text-emerald-800">{{ session('status') }}</div>
    @endif

    @if (session('error'))
        <div role="alert" class="mt-4 rounded-md bg-red-50 px-3 py-2 text-sm text-red-800">{{ session('error') }}</div>
    @endif

    <form wire:submit="login" class="mt-6 space-y-5" novalidate>
        <div>
            <label for="email" class="block text-sm font-medium">Adresse email</label>
            <input id="email" type="email" wire:model="email" autocomplete="username" autofocus required
                   @error('email') aria-invalid="true" aria-describedby="email-error" @enderror
                   class="mt-1 block w-full rounded-md border border-slate-300 px-3 py-2 text-base shadow-sm focus:border-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-500/30">
            @error('email')
                <p id="email-error" role="alert" class="mt-1 text-sm text-red-700">{{ $message }}</p>
            @enderror
        </div>

        <div>
            <label for="password" class="block text-sm font-medium">Mot de passe</label>
            <input id="password" type="password" wire:model="password" autocomplete="current-password" required
                   @error('password') aria-invalid="true" aria-describedby="password-error" @enderror
                   class="mt-1 block w-full rounded-md border border-slate-300 px-3 py-2 text-base shadow-sm focus:border-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-500/30">
            @error('password')
                <p id="password-error" role="alert" class="mt-1 text-sm text-red-700">{{ $message }}</p>
            @enderror
        </div>

        <div class="flex flex-wrap items-center justify-between gap-2">
            <label class="flex items-center gap-2 text-sm">
                <input type="checkbox" wire:model="remember" class="size-4 rounded border-slate-300 text-indigo-600 focus:ring-indigo-500">
                Rester connecté
            </label>
            <a href="{{ route('password.request') }}" class="text-sm font-medium text-indigo-700 hover:underline" wire:navigate>Mot de passe oublié ?</a>
        </div>

        <button type="submit" wire:loading.attr="disabled"
                class="w-full rounded-md bg-indigo-600 px-4 py-2.5 text-sm font-semibold text-white shadow-sm hover:bg-indigo-700 focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500 focus-visible:ring-offset-2 disabled:opacity-60">
            <span wire:loading.remove wire:target="login">Se connecter</span>
            <span wire:loading wire:target="login">Connexion…</span>
        </button>
    </form>
</div>
