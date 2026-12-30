<?php

namespace Tests\Unit;

use App\Enums\DocumentStage;
use App\Enums\StepState;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class DocumentStageTest extends TestCase
{
    /**
     * @return array<string, array{DocumentStage, list<StepState>}>
     */
    public static function stepsByStage(): array
    {
        [$done, $current, $waiting, $upcoming, $failed] = [StepState::Done, StepState::Current, StepState::Waiting, StepState::Upcoming, StepState::Failed];
        $skipped = StepState::Skipped;

        return [
            'attente de lecture' => [DocumentStage::AwaitingExtraction, [$waiting, $upcoming, $upcoming]],
            'lecture en cours' => [DocumentStage::Extracting, [$current, $upcoming, $upcoming]],
            'lecture échouée' => [DocumentStage::ExtractionFailed, [$failed, $skipped, $skipped]],
            'attente d’indexation' => [DocumentStage::AwaitingIndexing, [$done, $waiting, $upcoming]],
            'indexation en cours' => [DocumentStage::Indexing, [$done, $current, $upcoming]],
            'indexation en pause' => [DocumentStage::IndexingPaused, [$done, $current, $upcoming]],
            'indexation échouée' => [DocumentStage::IndexingFailed, [$done, $failed, $skipped]],
            'prêt' => [DocumentStage::Ready, [$done, $done, $done]],
        ];
    }

    /**
     * @param  list<StepState>  $expected
     */
    #[DataProvider('stepsByStage')]
    public function test_each_stage_gives_the_state_of_the_three_steps(DocumentStage $stage, array $expected): void
    {
        $this->assertSame($expected, $stage->steps());
    }

    /**
     * Un document déjà indexé reste utilisable (version précédente) : l'étape « Prêt » est terminée,
     * même pendant une réindexation ou après son échec.
     *
     * @return array<string, array{DocumentStage, list<StepState>}>
     */
    public static function stepsOfAUsableDocument(): array
    {
        [$done, $current, $waiting, $failed] = [StepState::Done, StepState::Current, StepState::Waiting, StepState::Failed];

        return [
            'réindexation en attente' => [DocumentStage::AwaitingIndexing, [$done, $waiting, $done]],
            'réindexation en cours' => [DocumentStage::Indexing, [$done, $current, $done]],
            'réindexation échouée' => [DocumentStage::IndexingFailed, [$done, $failed, $done]],
            'relecture échouée' => [DocumentStage::ExtractionFailed, [$failed, StepState::Skipped, $done]],
        ];
    }

    /**
     * @param  list<StepState>  $expected
     */
    #[DataProvider('stepsOfAUsableDocument')]
    public function test_the_ready_step_is_done_while_the_document_stays_usable(DocumentStage $stage, array $expected): void
    {
        $this->assertSame($expected, $stage->steps(isUsable: true));
    }

    public function test_every_stage_is_covered(): void
    {
        $this->assertCount(count(DocumentStage::cases()), self::stepsByStage());
    }
}
