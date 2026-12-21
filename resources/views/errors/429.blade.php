<x-layouts.guest :title="'Trop de requêtes'">
    <h1 class="text-xl font-semibold">Trop de requêtes</h1>
    <p class="mt-2 text-sm text-slate-600">Vous avez effectué trop de requêtes. Patientez un instant avant de réessayer.</p>
    <a href="{{ route('home') }}" class="mt-6 inline-block text-sm font-medium text-indigo-700 hover:underline">Retour à l’accueil</a>
</x-layouts.guest>
