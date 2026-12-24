<?php

namespace App\Enums;

/**
 * Où en est un document sur le parcours « extraction, indexation, prêt pour l'assistant ».
 *
 * Une seule valeur résume les deux statuts stockés (`extraction_status`, `indexing_status`),
 * la pause du chat et `indexed_at` : la liste, la page du document et les tests lisent la même.
 */
enum DocumentStage: string
{
    case AwaitingExtraction = 'awaiting_extraction';
    case Extracting = 'extracting';
    case ExtractionFailed = 'extraction_failed';
    case AwaitingIndexing = 'awaiting_indexing';
    case Indexing = 'indexing';
    case IndexingPaused = 'indexing_paused';
    case IndexingFailed = 'indexing_failed';
    case Ready = 'ready';

    /**
     * Un traitement est en cours ou va démarrer : la page se met à jour toute seule.
     */
    public function isInProgress(): bool
    {
        return match ($this) {
            self::AwaitingExtraction, self::Extracting, self::AwaitingIndexing, self::Indexing, self::IndexingPaused => true,
            self::ExtractionFailed, self::IndexingFailed, self::Ready => false,
        };
    }

    /**
     * État des trois étapes du parcours : extraction, indexation, prêt pour l'assistant.
     *
     * @return list<StepState>
     */
    public function steps(): array
    {
        return match ($this) {
            self::AwaitingExtraction, self::Extracting => [StepState::Current, StepState::Upcoming, StepState::Upcoming],
            self::ExtractionFailed => [StepState::Failed, StepState::Upcoming, StepState::Upcoming],
            self::AwaitingIndexing, self::Indexing, self::IndexingPaused => [StepState::Done, StepState::Current, StepState::Upcoming],
            self::IndexingFailed => [StepState::Done, StepState::Failed, StepState::Upcoming],
            self::Ready => [StepState::Done, StepState::Done, StepState::Done],
        };
    }

    /**
     * L'indexation tourne ou attend son tour (utile pour dire « mise à jour en cours »).
     */
    public function isIndexationRunning(): bool
    {
        return $this === self::AwaitingIndexing || $this === self::Indexing || $this === self::IndexingPaused;
    }
}
