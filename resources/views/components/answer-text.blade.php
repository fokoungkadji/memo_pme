@props(['segments', 'messageId'])

@php
    $anchorPrefix = 'source-'.$messageId.'-';
@endphp

{{--
    Texte d'une réponse enregistrée (tâche 21.3) : chaque numéro de citation qui correspond à une source
    citée est un lien vers elle. Tout passe par `{{ }}` (jamais de HTML venu du modèle) ; la boucle tient sur
    une seule ligne parce que `whitespace-pre-line` rendrait chaque saut de ligne du gabarit.
--}}
<p {{ $attributes->class('whitespace-pre-line wrap-anywhere') }}>@foreach ($segments as $segment)@if ($segment->sourceNumber !== null)<a href="#{{ $anchorPrefix }}{{ $segment->sourceNumber }}" class="link px-1 py-3" data-target="{{ $anchorPrefix }}{{ $segment->sourceNumber }}" aria-label="{{ __('assistant.sources.go_to', ['number' => $segment->sourceNumber]) }}" x-on:click="goToSource($event)">{{ $segment->text }}</a>@else{{ $segment->text }}@endif@endforeach</p>
