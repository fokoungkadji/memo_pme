@props(['as' => 'section', 'title' => null, 'headingId' => null, 'tone' => 'default'])

{{--
    Carte : un bloc de contenu sur la surface, bordé (pas d'ombre). Avec `title`, un
    titre <h2 id="heading-id"> est rendu et nomme la section (aria-labelledby).
    tone="danger" pour une zone d'action destructive.
--}}
@php
    $isDanger = $tone === 'danger';
    $labelled = $title !== null && $headingId !== null;
@endphp

<{{ $as }} {{ $attributes->merge($labelled ? ['aria-labelledby' => $headingId] : [])->class([
    'rounded-card border bg-surface p-5 sm:p-6',
    'border-danger/40' => $isDanger,
    'border-line' => ! $isDanger,
]) }}>
    @if ($title !== null)
        <h2 {{ (new \Illuminate\View\ComponentAttributeBag(array_filter(['id' => $headingId])))->class(['text-lg font-semibold', 'text-danger' => $isDanger, 'text-ink' => ! $isDanger]) }}>{{ $title }}</h2>
    @endif

    {{ $slot }}
</{{ $as }}>
