@props(['href'])

{{-- Marque de l'application : pastille et nom, lien vers l'accueil de l'espace. --}}
<a href="{{ $href }}" {{ $attributes->class(['inline-flex items-center gap-2.5 rounded-md text-base font-semibold tracking-tight text-ink']) }}>
    <span aria-hidden="true" class="grid size-7 place-items-center rounded-[7px] bg-accent text-sm font-semibold text-on-accent">M</span>
    {{ config('app.name') }}
</a>
