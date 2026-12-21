<x-layouts.guest :title="'Une erreur est survenue'">
    <h1 class="text-xl font-semibold">Une erreur est survenue</h1>
    <p class="mt-2 text-sm text-slate-600">Un problème est survenu de notre côté. Réessayez dans quelques instants.</p>
    <a href="{{ url('/') }}" class="mt-6 inline-block text-sm font-medium text-indigo-700 hover:underline">Retour à l’accueil</a>
</x-layouts.guest>
