{{-- Accueil provisoire, en attendant la page d'accueil de la tâche 14. --}}
<x-layouts.guest :title="'Accueil'">
    @if (session('status'))
        <x-alert type="success" class="mb-4">{{ session('status') }}</x-alert>
    @endif

    <h1 class="text-xl font-semibold tracking-tight">Posez vos questions à vos propres documents</h1>
    <p class="mt-2 text-sm leading-relaxed text-muted">
        {{ config('app.name') }} est l’assistant documentaire des PME : déposez vos procédures, contrats et devis, puis interrogez-les en langage naturel. Les réponses viennent uniquement de vos documents.
    </p>

    <div class="mt-6 flex flex-col gap-3 sm:flex-row">
        @auth
            <x-button :href="route('documents.index')">Accéder à mes documents</x-button>
        @else
            <x-button :href="route('login')">Se connecter</x-button>
            <x-button :href="route('register')" variant="secondary">Créer un compte</x-button>
        @endauth
    </div>
</x-layouts.guest>
