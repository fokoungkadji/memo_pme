{{--
    Message affiché après une action (envoi d'un formulaire, clic sur un bouton, retour après
    redirection) : il reçoit le focus dès qu'il apparaît (Alpine `focusOnShow`), pour que le
    lecteur d'écran l'annonce et que la navigation au clavier reprenne là, au lieu de retomber
    au début de la page. Envelopper un <x-alert> ; `wire:key` qui change = nouveau focus.
--}}
<div x-data="focusOnShow" tabindex="-1" {{ $attributes->class('rounded-card') }}>
    {{ $slot }}
</div>
