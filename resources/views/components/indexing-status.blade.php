@props(['status'])

{{-- Badge de l'état de l'indexation d'un document (espace administrateur). --}}
@php
    $tone = match ($status) {
        \App\Enums\IndexingStatus::Completed => 'success',
        \App\Enums\IndexingStatus::Failed => 'danger',
        \App\Enums\IndexingStatus::Processing => 'accent',
        default => 'neutral',
    };
@endphp

<x-badge :tone="$tone" :pulse="$status === \App\Enums\IndexingStatus::Processing" {{ $attributes }}>
    <span class="sr-only">Indexation :</span>
    {{ $status->label() }}
</x-badge>
