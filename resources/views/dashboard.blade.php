<x-layouts.app :title="'Tableau de bord'">
    @if (session('status'))
        <div role="status" class="mb-4 rounded-md bg-emerald-50 px-3 py-2 text-sm text-emerald-800">{{ session('status') }}</div>
    @endif

    <h1 class="text-2xl font-semibold">Bienvenue, {{ auth()->user()->name }}</h1>
    <p class="mt-2 text-slate-600">Votre compte est prêt. Le dépôt et l’interrogation de vos documents arriveront bientôt.</p>
</x-layouts.app>
