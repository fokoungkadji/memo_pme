@props(['id', 'title', 'controller' => 'confirmDialog'])

{{--
    Fenêtre de confirmation. Le déclencheur (slot `trigger`) et la fenêtre partagent
    le composant Alpine `controller` (resources/js/app.js) : show() ouvre, cancel()
    ferme. Fenêtre ouverte : focus piégé et défilement bloqué (x-trap, plugin Focus
    d'Alpine fourni avec Livewire), aria-modal pour les lecteurs d'écran, fermeture
    par Échap ou clic sur le fond, focus rendu au déclencheur à la fermeture.
    Pas de modificateur `.inert` : il pose aria-hidden sur le reste de la page, que
    Livewire efface au rafraîchissement suivant (wire:poll), d'où un état incohérent.

    Le contenu (slot) peut contenir un formulaire et ses propres boutons ; sinon les
    boutons vont dans le slot `actions`. Le premier élément focusable reçoit le focus
    à l'ouverture : y placer le bouton d'annulation, ou le champ à remplir.
--}}
<div x-data="{{ $controller }}" {{ $attributes }}>
    {{ $trigger }}

    <div x-show="open" x-cloak
         x-on:keydown.escape="cancel()"
         x-on:click.self="cancel()"
         class="fixed inset-0 z-50 flex items-end justify-center bg-backdrop p-4 sm:items-center">
        <div id="{{ $id }}" role="dialog" aria-modal="true" aria-labelledby="{{ $id }}-title"
             x-trap.noscroll="open"
             class="max-h-full w-full max-w-md overflow-y-auto rounded-sheet bg-surface p-5 shadow-xl sm:p-6">
            <h2 id="{{ $id }}-title" class="text-lg font-semibold text-ink">{{ $title }}</h2>

            <div class="mt-2">{{ $slot }}</div>

            @isset($actions)
                <div class="mt-6 flex flex-col-reverse gap-3 sm:flex-row sm:justify-end">{{ $actions }}</div>
            @endisset
        </div>
    </div>
</div>
