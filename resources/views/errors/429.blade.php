<x-layouts.guest :title="'Trop de requêtes'">
    <h1 class="text-xl font-semibold tracking-tight">Trop de requêtes</h1>
    <p class="mt-2 text-sm leading-relaxed text-muted">Vous avez effectué trop de requêtes. Patientez un instant avant de réessayer.</p>
    <a href="{{ route('home') }}" class="link mt-6 inline-block text-sm">Retour à l’accueil</a>
</x-layouts.guest>
