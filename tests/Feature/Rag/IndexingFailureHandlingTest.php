<?php

namespace Tests\Feature\Rag;

use App\Ai\Contracts\EmbeddingGenerator;
use App\Ai\Exceptions\AiInvalidResponseException;
use App\Ai\Exceptions\AiNetworkException;
use App\Ai\Exceptions\AiProviderUnavailableException;
use App\Ai\Exceptions\AiQueueTimeoutException;
use App\Ai\Exceptions\AiQuotaExceededException;
use App\Enums\IndexingFailure;
use App\Enums\IndexingStatus;
use App\Jobs\EmbedDocumentChunks;
use App\Jobs\StartDocumentIndexing;
use App\Models\Document;
use Illuminate\Contracts\Queue\Job;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Queue\MaxAttemptsExceededException;
use Illuminate\Queue\TimeoutExceededException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;

class IndexingFailureHandlingTest extends IndexingTestCase
{
    /**
     * Prépare un passage prêt pour le premier lot, sans exécuter les lots.
     *
     * @return array{Document, EmbedDocumentChunks}
     */
    private function startedRun(?string $text = null): array
    {
        Queue::fake();
        $document = $this->documentWithText($text);
        $start = new StartDocumentIndexing($document->id);
        $this->app->call([$start, 'handle']);

        return [$document, new EmbedDocumentChunks($document->id, $start->run)];
    }

    public function test_a_transient_error_is_rethrown_so_the_queue_retries_with_a_growing_delay(): void
    {
        [$document, $job] = $this->startedRun();
        $failing = new FailingEmbeddings($this->embeddings, failOnCall: 1, exception: AiProviderUnavailableException::serverError('fake', 503));
        $this->app->instance(EmbeddingGenerator::class, $failing);

        try {
            $this->app->call([$job, 'handle']);
            $this->fail('Une erreur passagère doit être relancée.');
        } catch (AiProviderUnavailableException) {
            // attendu
        }

        $this->assertSame(IndexingStatus::Processing, $document->refresh()->indexing_status);
        $this->assertSame([30, 120, 300], $job->backoff());
        $this->assertSame(3, $job->maxExceptions);
        $this->assertSame(0, $job->tries, 'Le nombre d’essais du worker (1) ne doit pas s’appliquer.');
        $this->assertTrue($job->retryUntil() > now()->addMinutes(30));
    }

    public function test_once_the_retries_are_exhausted_the_document_fails_with_a_simple_message(): void
    {
        [$document, $job] = $this->startedRun();

        $job->failed(AiProviderUnavailableException::serverError('fake', 503));

        $document->refresh();
        $this->assertSame(IndexingStatus::Failed, $document->indexing_status);
        $this->assertSame(IndexingFailure::AiUnavailable, $document->indexing_failure);
        $this->assertNull($document->indexing_run);
        $this->assertSame(0, DB::table('document_chunk_drafts')->count());
        $this->assertStringContainsString('momentanément indisponible', $document->indexing_failure->message());
    }

    public function test_an_open_circuit_puts_the_job_back_for_later_without_failing_the_document(): void
    {
        [$document, $job] = $this->startedRun();
        $failing = new FailingEmbeddings($this->embeddings, failOnCall: 1, exception: AiProviderUnavailableException::circuitOpen('fake'));
        $this->app->instance(EmbeddingGenerator::class, $failing);
        $queueJob = Mockery::mock(Job::class);
        $queueJob->shouldReceive('release')->once()->with(20);
        $job->setJob($queueJob);

        $this->app->call([$job, 'handle']);

        $this->assertSame(IndexingStatus::Processing, $document->refresh()->indexing_status);
        $this->assertGreaterThan(0, DB::table('document_chunk_drafts')->count());
    }

    public function test_a_definitive_error_fails_the_document_at_once(): void
    {
        [$document, $job] = $this->startedRun();
        $failing = new FailingEmbeddings($this->embeddings, failOnCall: 1, exception: AiInvalidResponseException::wrongDimension('fake', 768, 512));
        $this->app->instance(EmbeddingGenerator::class, $failing);

        $this->app->call([$job, 'handle']);

        $document->refresh();
        $this->assertSame(IndexingStatus::Failed, $document->indexing_status);
        $this->assertSame(IndexingFailure::AiRejected, $document->indexing_failure);
    }

    public function test_the_technical_error_is_logged_without_the_content_of_the_document(): void
    {
        $secret = 'CLAUSE-CONFIDENTIELLE-7731';
        [$document, $job] = $this->startedRun("Titre\n\nLe {$secret} reste privé. ".str_repeat('Un texte. ', 30));
        $failing = new FailingEmbeddings($this->embeddings, failOnCall: 1, exception: AiInvalidResponseException::unreadable('fake'));
        $this->app->instance(EmbeddingGenerator::class, $failing);
        $logged = [];
        Event::listen(MessageLogged::class, function (MessageLogged $event) use (&$logged): void {
            $logged[] = $event->message.json_encode($event->context);
        });

        $this->app->call([$job, 'handle']);

        $logs = implode("\n", $logged);
        $this->assertStringContainsString('Indexation du document impossible', $logs);
        $this->assertStringContainsString((string) $document->id, $logs);
        $this->assertStringNotContainsString($secret, $logs);
        $this->assertStringNotContainsString($secret, (string) $document->refresh()->indexing_failure?->message());
    }

    public function test_a_database_error_never_repeats_the_values_of_the_query(): void
    {
        $secret = 'CLAUSE-CONFIDENTIELLE-9182';
        Queue::fake();
        $document = $this->documentWithText("{$secret} ".str_repeat('Un texte. ', 30));
        DB::statement('ALTER TABLE document_chunk_drafts MODIFY content VARCHAR(5) NOT NULL');

        try {
            $this->app->call([new StartDocumentIndexing($document->id), 'handle']);
            $this->fail('L’écriture trop longue aurait dû échouer.');
        } catch (RuntimeException $exception) {
            $this->assertStringNotContainsString($secret, $exception->getMessage());
            $this->assertNull($exception->getPrevious());
        } finally {
            DB::statement('ALTER TABLE document_chunk_drafts MODIFY content TEXT NOT NULL');
        }
    }

    /**
     * @return array<string, array{Throwable|null, IndexingFailure}>
     */
    public static function failureCauses(): array
    {
        return [
            'délai du job' => [new TimeoutExceededException, IndexingFailure::Timeout],
            'worker disparu' => [new MaxAttemptsExceededException, IndexingFailure::Unknown],
            'erreur inconnue' => [new RuntimeException('boom'), IndexingFailure::Unknown],
            'aucune erreur' => [null, IndexingFailure::Unknown],
            'réseau' => [AiNetworkException::dropped('fake'), IndexingFailure::AiUnavailable],
            'attente de file' => [AiQueueTimeoutException::full(2), IndexingFailure::AiUnavailable],
            'refus (clé fausse)' => [AiProviderUnavailableException::rejected('fake', 401), IndexingFailure::AiRejected],
            'quota' => [AiQuotaExceededException::busy('fake', 503), IndexingFailure::AiUnavailable],
            'réponse invalide' => [AiInvalidResponseException::unreadable('fake'), IndexingFailure::AiRejected],
        ];
    }

    #[DataProvider('failureCauses')]
    public function test_failed_maps_every_cause_to_a_simple_failure(?\Throwable $exception, IndexingFailure $expected): void
    {
        [$document, $job] = $this->startedRun();

        $job->failed($exception);

        $this->assertSame($expected, $document->refresh()->indexing_failure);
        $this->assertNotSame('', $expected->message());
    }

    public function test_the_start_job_also_marks_the_failure_when_the_queue_gives_up(): void
    {
        Queue::fake();
        $document = $this->documentWithText();
        $start = new StartDocumentIndexing($document->id);
        $this->app->call([$start, 'handle']);

        $start->failed(new RuntimeException('boom'));

        $this->assertSame(IndexingStatus::Failed, $document->refresh()->indexing_status);
        $this->assertSame([10, 60, 300], $start->backoff());
    }

    public function test_every_failure_has_a_message_in_the_lang_file(): void
    {
        foreach (IndexingFailure::cases() as $failure) {
            $this->assertNotSame('documents.indexing.failures.'.$failure->value, $failure->message());
        }

        foreach (IndexingStatus::cases() as $status) {
            $this->assertNotSame('documents.indexing.statuses.'.$status->value, $status->label());
        }
    }
}
