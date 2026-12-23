{{--
    Message de problème de connexion (réseau coupé, délai dépassé, erreur du serveur), affiché par
    le gestionnaire global des requêtes Livewire (resources/js/app.js, `connectionAlert`).
    Masqué tant qu'aucun problème n'est signalé ; mêmes couleurs que <x-alert type="error">.
--}}
<div x-data="connectionAlert"
     x-on:connection-problem.window="show($event)"
     x-on:connection-recovered.window="hide()"
     x-show="visible" x-cloak
     role="alert"
     class="fixed inset-x-4 bottom-4 z-50 mx-auto flex max-w-md items-start gap-2.5 rounded-lg border border-line bg-danger-soft px-3.5 py-3 text-sm text-danger shadow-lg">
    <x-icon name="x-circle" size="size-5 -mt-px" />
    <p class="min-w-0 flex-1 break-words" x-text="message"></p>
    <button type="button" x-on:click="hide()" class="-m-1 rounded p-1 hover:bg-hover" aria-label="Fermer le message">
        <x-icon name="x-mark" size="size-4" />
    </button>
</div>
