<x-layouts.guest :title="'Accès refusé'">
    <h1 class="text-xl font-semibold tracking-tight">Accès refusé</h1>
    <p class="mt-2 text-sm leading-relaxed text-muted">Vous n’avez pas le droit d’accéder à cette page.</p>
    <a href="{{ route('home') }}" class="link mt-6 inline-block text-sm">Retour à l’accueil</a>
</x-layouts.guest>
