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
        [$done, $current, $upcoming, $failed] = [StepState::Done, StepState::Current, StepState::Upcoming, StepState::Failed];

        return [
            'attente de lecture' => [DocumentStage::AwaitingExtraction, [$current, $upcoming, $upcoming]],
            'lecture en cours' => [DocumentStage::Extracting, [$current, $upcoming, $upcoming]],
            'lecture échouée' => [DocumentStage::ExtractionFailed, [$failed, $upcoming, $upcoming]],
            'attente d’indexation' => [DocumentStage::AwaitingIndexing, [$done, $current, $upcoming]],
            'indexation en cours' => [DocumentStage::Indexing, [$done, $current, $upcoming]],
            'indexation en pause' => [DocumentStage::IndexingPaused, [$done, $current, $upcoming]],
            'indexation échouée' => [DocumentStage::IndexingFailed, [$done, $failed, $upcoming]],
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

    public function test_every_stage_is_covered(): void
    {
        $this->assertCount(count(DocumentStage::cases()), self::stepsByStage());
    }
}
