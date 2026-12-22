@props(['name', 'label' => null, 'size' => 'size-5'])

{{--
    Icône Heroicons « outline » en SVG intégré (App\Enums\Icon : un nom inconnu lève
    une erreur). Décorative par défaut (aria-hidden) ; avec `label`, annoncée comme
    une image. Un bouton qui n'a qu'une icône porte lui-même son aria-label.
--}}
@php($icon = \App\Enums\Icon::from($name))

<svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"
     @if ($label === null) aria-hidden="true" @else role="img" aria-label="{{ $label }}" @endif
     {{ $attributes->class(['shrink-0', $size]) }}>
    @foreach ($icon->paths() as $path)
        <path stroke-linecap="round" stroke-linejoin="round" d="{{ $path }}"/>
    @endforeach
</svg>
