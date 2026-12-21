<x-layouts.guest :title="'Accès refusé'">
    <h1 class="text-xl font-semibold">Accès refusé</h1>
    <p class="mt-2 text-sm text-slate-600">Vous n’avez pas le droit d’accéder à cette page.</p>
    <a href="{{ route('home') }}" class="mt-6 inline-block text-sm font-medium text-indigo-700 hover:underline">Retour à l’accueil</a>
</x-layouts.guest>
