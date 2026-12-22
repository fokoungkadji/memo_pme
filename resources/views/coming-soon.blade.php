{{--
    Page d'une rubrique de la barre latérale pas encore construite (routes/web.php).
    $title : nom de la rubrique, tel qu'il apparaît dans la barre latérale.
--}}
<x-layouts.app :title="$title">
    <x-page-header :title="$title" />

    <x-empty-state title="Bientôt disponible" icon="clock" class="mt-8">
        Cette rubrique est en cours de construction. En attendant, vous pouvez déposer
        et consulter vos documents.

        <x-slot:actions>
            <x-button :href="route('documents.index')" variant="secondary">
                <x-icon name="document-text" />
                Mes documents
            </x-button>
        </x-slot:actions>
    </x-empty-state>
</x-layouts.app>
