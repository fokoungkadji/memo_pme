<x-layouts.guest :title="'Page introuvable'">
    <h1 class="text-xl font-semibold">Page introuvable</h1>
    <p class="mt-2 text-sm text-slate-600">La page demandée n’existe pas ou a été déplacée.</p>
    <a href="{{ route('home') }}" class="mt-6 inline-block text-sm font-medium text-indigo-700 hover:underline">Retour à l’accueil</a>
</x-layouts.guest>
