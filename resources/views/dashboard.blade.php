<x-layouts.app :title="'Tableau de bord'">
    @if (session('status'))
        <x-alert type="success" class="mb-4">{{ session('status') }}</x-alert>
    @endif

    <x-page-header :title="'Bienvenue, '.auth()->user()->name"
                   description="Déposez vos documents, puis posez vos questions à l’assistant." />

    <div class="mt-6 flex flex-col gap-3 sm:flex-row">
        <x-button :href="route('documents.index')">
            <x-icon name="document-text" />
            Gérer mes documents
        </x-button>
        <x-button variant="secondary" :href="route('assistant')">
            <x-icon name="chat-bubble-left-right" />
            Poser une question
        </x-button>
    </div>
</x-layouts.app>
