<x-layouts.guest :title="'Session expirée'">
    <h1 class="text-xl font-semibold">Session expirée</h1>
    <p class="mt-2 text-sm text-slate-600">Votre session a expiré. Rechargez la page puis réessayez.</p>
    <a href="{{ route('home') }}" class="mt-6 inline-block text-sm font-medium text-indigo-700 hover:underline">Retour à l’accueil</a>
</x-layouts.guest>
