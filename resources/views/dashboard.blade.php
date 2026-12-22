<x-layouts.app :title="'Tableau de bord'">
    @if (session('status'))
        <x-alert type="success" class="mb-4">{{ session('status') }}</x-alert>
    @endif

    <x-page-header :title="'Bienvenue, '.auth()->user()->name"
                   description="Votre compte est prêt. Déposez vos documents pour pouvoir bientôt les interroger." />

    <x-button :href="route('documents.index')" class="mt-6">
        <x-icon name="document-text" />
        Gérer mes documents
    </x-button>
</x-layouts.app>
