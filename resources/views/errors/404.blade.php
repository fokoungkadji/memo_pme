<x-layouts.guest :title="'Page introuvable'">
    <h1 class="text-xl font-semibold tracking-tight">Page introuvable</h1>
    <p class="mt-2 text-sm leading-relaxed text-muted">La page demandée n’existe pas ou a été déplacée.</p>
    <a href="{{ route('home') }}" class="link mt-6 inline-block text-sm">Retour à l’accueil</a>
</x-layouts.guest>
