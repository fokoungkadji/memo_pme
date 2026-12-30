@props(['status', 'extraction' => null])

{{-- Badge de l'état de l'indexation d'un document (espace administrateur). --}}
@php
    // Le texte n’a pas pu être lu : la préparation n’aura pas lieu, « En attente » serait faux.
    $isSkipped = $extraction === \App\Enums\ExtractionStatus::Failed && $status === \App\Enums\IndexingStatus::Pending;
    $tone = match ($status) {
        \App\Enums\IndexingStatus::Completed => 'success',
        \App\Enums\IndexingStatus::Failed => 'danger',
        \App\Enums\IndexingStatus::Processing => 'accent',
        default => 'neutral',
    };
@endphp

<x-badge :tone="$tone" :pulse="$status === \App\Enums\IndexingStatus::Processing" {{ $attributes }}>
    <span class="sr-only">Préparation de la recherche :</span>
    {{ $isSkipped ? \App\Enums\StepState::Skipped->label() : $status->label() }}
</x-badge>
