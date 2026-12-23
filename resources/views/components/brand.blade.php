@props(['href'])

{{--
    Marque de l'application : pastille et nom, lien vers l'accueil de l'espace.
    Dans la barre latérale repliée (variante `collapsed`), seule la pastille reste visible.
--}}
<a href="{{ $href }}" {{ $attributes->class(['inline-flex min-h-11 items-center gap-2.5 rounded-md text-base font-semibold tracking-tight text-ink']) }}>
    <span aria-hidden="true" class="grid size-7 shrink-0 place-items-center rounded-[7px] bg-accent text-sm font-semibold text-on-accent">M</span>
    <span class="collapsed:sr-only">{{ config('app.name') }}</span>
</a>
