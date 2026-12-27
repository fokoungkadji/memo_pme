@props(['variant' => 'primary', 'size' => 'md', 'href' => null, 'type' => 'button'])

{{--
    Bouton commun. Variantes : primary (action principale), secondary (action
    neutre, annulation), danger (action destructive, toujours précédée d'une
    confirmation). Avec `href`, rendu en lien (navigation) ; sinon en <button>,
    de type "button" par défaut pour ne jamais envoyer un formulaire par erreur.
    Les attributs reçus (wire:*, x-*, aria-*, class) sont transmis tels quels.
    Taille : md (par défaut) ou sm (en-tête). Passer `size` plutôt que des classes de
    hauteur ou de marge : deux classes Tailwind concurrentes ne se remplacent pas.
    Chargement : Livewire pose `data-loading` sur l'élément qui a lancé la requête (le
    bouton, ou le formulaire pour un envoi) ; le petit cercle `.button-spinner` (app.css)
    s'affiche alors dans le bouton, en plus de l'aspect neutre des boutons désactivés (fond et texte des couleurs `surface-muted` et `muted`, déjà vérifiées par ThemeContrastTest : plus d'opacité réduite, qui faisait tomber le contraste). `aria-disabled` a le même aspect (bouton qui garde le focus).
--}}
@php
    $sizes = [
        'md' => 'min-h-11 px-4 py-2 lg:min-h-10',
        'sm' => 'min-h-11 px-3 py-1.5 lg:min-h-9',
    ];

    $variants = [
        'primary' => 'bg-accent text-on-accent hover:bg-accent-hover',
        'secondary' => 'border border-line-strong bg-surface text-ink hover:bg-hover',
        'danger' => 'bg-danger text-on-accent hover:bg-danger-hover',
    ];

    $classes = [
        'inline-flex items-center justify-center gap-2 rounded-md text-center text-sm font-medium transition-colors disabled:cursor-not-allowed disabled:border disabled:border-line-strong disabled:bg-surface-muted disabled:text-muted disabled:hover:bg-surface-muted aria-disabled:cursor-not-allowed aria-disabled:border aria-disabled:border-line-strong aria-disabled:bg-surface-muted aria-disabled:text-muted aria-disabled:hover:bg-surface-muted',
        $sizes[$size] ?? throw new InvalidArgumentException("Taille de bouton inconnue : {$size}"),
        $variants[$variant] ?? throw new InvalidArgumentException("Variante de bouton inconnue : {$variant}"),
    ];
@endphp

@if ($href !== null)
    <a href="{{ $href }}" {{ $attributes->class($classes) }}>{{ $slot }}</a>
@else
    <button type="{{ $type }}" {{ $attributes->class($classes) }}>{{ $slot }}<span class="button-spinner" aria-hidden="true"></span></button>
@endif
