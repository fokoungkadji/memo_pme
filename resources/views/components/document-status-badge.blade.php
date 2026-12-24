@props(['progress', 'compact' => false])

{{--
    Badge de statut d'un document (liste et page du document) : l'étape du parcours, en un mot.
    « Prêt pour l'assistant » n'apparaît que si le document est indexé (indexed_at) ; un document
    déjà indexé qui est réindexé le reste, avec « mise à jour en cours ». `compact` donne la version
    courte de ce dernier libellé (liste, petits écrans).
--}}
@php
    use App\Enums\DocumentStage;

    $stage = $progress->stage;
    $isUpdating = $progress->isReindexing;

    [$tone, $key] = match (true) {
        $isUpdating => ['success', $compact ? 'ready_updating_short' : 'ready_updating'],
        $stage === DocumentStage::AwaitingExtraction => ['neutral', 'awaiting_extraction'],
        $stage === DocumentStage::Extracting => ['accent', 'extracting'],
        $stage === DocumentStage::ExtractionFailed => ['danger', 'extraction_failed'],
        $stage === DocumentStage::AwaitingIndexing => ['neutral', 'awaiting_indexing'],
        $stage === DocumentStage::Indexing => ['accent', $progress->percent === null ? 'indexing' : 'indexing_percent'],
        $stage === DocumentStage::IndexingPaused => ['warning', 'indexing_paused'],
        $stage === DocumentStage::IndexingFailed => ['danger', 'indexing_failed'],
        $stage === DocumentStage::Ready => ['success', 'ready'],
    };
@endphp

<x-badge :tone="$tone" :pulse="$stage === DocumentStage::Extracting || $stage === DocumentStage::Indexing" {{ $attributes }}>
    <span class="sr-only">{{ __('documents.progress.badge_prefix') }}</span>
    {{ __('documents.progress.badges.'.$key, ['percent' => $progress->percent]) }}
</x-badge>
