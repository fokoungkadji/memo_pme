@props(['status'])

{{-- Badge de l'état de l'extraction du texte (liste et détail d'un document). --}}
@php
    $tone = match ($status) {
        \App\Enums\ExtractionStatus::Completed => 'success',
        \App\Enums\ExtractionStatus::Failed => 'danger',
        \App\Enums\ExtractionStatus::Processing => 'accent',
        default => 'neutral',
    };
@endphp

<x-badge :tone="$tone" :pulse="$status === \App\Enums\ExtractionStatus::Processing" {{ $attributes }}>
    <span class="sr-only">Lecture du texte :</span>
    {{ $status->label() }}
</x-badge>
