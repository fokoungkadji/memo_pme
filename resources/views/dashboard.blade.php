<x-layouts.app :title="'Tableau de bord'">
    @if (session('status'))
        <div role="status" class="mb-4 rounded-md bg-emerald-50 px-3 py-2 text-sm text-emerald-800">{{ session('status') }}</div>
    @endif

    <h1 class="text-2xl font-semibold">Bienvenue, {{ auth()->user()->name }}</h1>
    <p class="mt-2 text-slate-600">Votre compte est prêt. Déposez vos documents pour pouvoir bientôt les interroger.</p>
    <a href="{{ route('documents.index') }}"
       class="mt-4 inline-block rounded-md bg-indigo-600 px-4 py-2.5 text-sm font-semibold text-white shadow-sm hover:bg-indigo-700 focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500 focus-visible:ring-offset-2">
        Gérer mes documents
    </a>
</x-layouts.app>
