@props(['href', 'icon', 'label', 'active' => false])

{{--
    Lien de la barre latérale. Lien actif : aria-current="page" et « onglet » blanc qui
    se prolonge dans la feuille de contenu (sur ordinateur). Barre repliée (variante
    `collapsed`) : icône seule, nom gardé pour les lecteurs d'écran et montré dans une
    infobulle au survol ou au focus.
--}}
@php
    $linkAttributes = new \Illuminate\View\ComponentAttributeBag(array_filter([
        'href' => $href,
        'aria-current' => $active ? 'page' : null,
    ]));
@endphp

<li>
    <a {{ $linkAttributes->class([
        'group/link relative z-10 flex h-11 items-center lg:h-10 gap-3 rounded-md px-3 text-sm transition-colors',
        'mr-3 bg-surface font-semibold text-accent lg:-mr-px lg:rounded-r-none' => $active,
        'mr-3 font-medium text-ink-soft hover:bg-hover hover:text-ink' => ! $active,
    ]) }}>
        <x-icon :name="$icon" />
        <span class="truncate collapsed:sr-only">{{ $label }}</span>
        <span aria-hidden="true"
              class="pointer-events-none absolute top-1/2 left-full z-50 ml-3 hidden -translate-y-1/2 whitespace-nowrap rounded-md bg-ink px-2.5 py-1 text-xs font-medium text-surface shadow-md collapsed:group-hover/link:block collapsed:group-focus-visible/link:block">
            {{ $label }}
        </span>
    </a>
</li>
