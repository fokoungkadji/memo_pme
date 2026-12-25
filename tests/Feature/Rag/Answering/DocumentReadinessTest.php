<?php

namespace Tests\Feature\Rag\Answering;

use App\Enums\ExtractionStatus;
use App\Enums\IndexingStatus;
use App\Enums\NoSourcesReason;
use App\Models\Document;
use App\Models\User;
use App\Services\Rag\Answering\DocumentReadiness;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Pourquoi une question ne peut pas encore être cherchée (tâche 20.5) : aucun document, documents en
 * préparation, documents inutilisables. Dès qu'un document est prêt, aucune raison : la recherche se
 * fait sur les documents prêts, même si d'autres sont en préparation ou en échec.
 */
class DocumentReadinessTest extends TestCase
{
    use RefreshDatabase;

    public function test_an_account_without_documents_has_nothing_to_search(): void
    {
        $this->assertSame(NoSourcesReason::NoDocuments, $this->reasonFor(User::factory()->create()));
    }

    public function test_documents_of_other_accounts_do_not_count(): void
    {
        $user = User::factory()->create();
        Document::factory()->indexed()->create();

        $this->assertSame(NoSourcesReason::NoDocuments, $this->reasonFor($user));
    }

    public function test_a_document_still_being_extracted_means_documents_are_preparing(): void
    {
        $user = User::factory()->create();
        $this->document($user, ExtractionStatus::Processing, IndexingStatus::Pending);

        $this->assertSame(NoSourcesReason::DocumentsPreparing, $this->reasonFor($user));
    }

    public function test_an_extracted_document_waiting_for_its_index_means_documents_are_preparing(): void
    {
        $user = User::factory()->create();
        $this->document($user, ExtractionStatus::Completed, IndexingStatus::Pending);

        $this->assertSame(NoSourcesReason::DocumentsPreparing, $this->reasonFor($user));
    }

    public function test_a_document_being_indexed_for_the_first_time_means_documents_are_preparing(): void
    {
        $user = User::factory()->create();
        $this->document($user, ExtractionStatus::Completed, IndexingStatus::Processing);

        $this->assertSame(NoSourcesReason::DocumentsPreparing, $this->reasonFor($user));
    }

    public function test_when_every_document_failed_none_can_be_prepared(): void
    {
        $user = User::factory()->create();
        $this->document($user, ExtractionStatus::Failed, IndexingStatus::Pending);
        $this->document($user, ExtractionStatus::Completed, IndexingStatus::Failed);

        $this->assertSame(NoSourcesReason::DocumentsUnusable, $this->reasonFor($user));
    }

    public function test_a_failed_document_next_to_a_document_in_preparation_still_means_preparing(): void
    {
        $user = User::factory()->create();
        $this->document($user, ExtractionStatus::Failed, IndexingStatus::Pending);
        $this->document($user, ExtractionStatus::Completed, IndexingStatus::Processing);

        $this->assertSame(NoSourcesReason::DocumentsPreparing, $this->reasonFor($user));
    }

    public function test_one_ready_document_is_enough_even_next_to_documents_in_preparation_or_failed(): void
    {
        $user = User::factory()->create();
        Document::factory()->for($user)->indexed()->create();
        $this->document($user, ExtractionStatus::Processing, IndexingStatus::Pending);
        $this->document($user, ExtractionStatus::Completed, IndexingStatus::Processing);
        $this->document($user, ExtractionStatus::Failed, IndexingStatus::Pending);

        $this->assertNull($this->reasonFor($user));
    }

    public function test_a_document_that_is_being_reindexed_or_failed_its_reindexing_stays_ready(): void
    {
        $user = User::factory()->create();
        $reindexing = Document::factory()->for($user)->indexed()->create();
        $reindexing->forceFill(['indexing_status' => IndexingStatus::Failed])->save();

        $this->assertNull($this->reasonFor($user), 'Les anciens morceaux restent trouvables (indexed_at).');
    }

    private function reasonFor(User $user): ?NoSourcesReason
    {
        return app(DocumentReadiness::class)->blockingReason($user);
    }

    private function document(User $user, ExtractionStatus $extraction, IndexingStatus $indexing): Document
    {
        $document = Document::factory()->for($user)->create();
        $document->forceFill(['extraction_status' => $extraction, 'indexing_status' => $indexing])->save();

        return $document;
    }
}
