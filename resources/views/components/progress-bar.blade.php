@props(['value', 'max', 'label', 'text'])

{{--
    Barre de progression accessible. Élément <progress> natif : la largeur du remplissage vient de
    ses attributs `value` et `max` (aucun style en ligne, la CSP les bloque) et son aspect de
    l'utilitaire `progress-bar` (resources/css/app.css). `text` est la valeur lue par les lecteurs
    d'écran (« 40 morceaux sur 179 ») ; la barre n'est jamais dans une région aria-live : elle
    ne doit pas annoncer chaque morceau.
--}}
<progress role="progressbar"
          value="{{ $value }}" max="{{ $max }}"
          aria-valuemin="0" aria-valuenow="{{ $value }}" aria-valuemax="{{ $max }}"
          aria-valuetext="{{ $text }}" aria-label="{{ $label }}"
          {{ $attributes->class(['progress-bar']) }}></progress>
