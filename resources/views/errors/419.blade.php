<x-layouts.guest :title="'Session expirée'">
    <h1 class="text-xl font-semibold tracking-tight">Session expirée</h1>
    <p class="mt-2 text-sm leading-relaxed text-muted">Votre session a expiré. Rechargez la page puis réessayez.</p>
    <a href="{{ route('home') }}" class="link mt-6 inline-block text-sm">Retour à l’accueil</a>
</x-layouts.guest>
