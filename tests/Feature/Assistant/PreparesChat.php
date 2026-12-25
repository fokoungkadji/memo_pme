<?php

namespace Tests\Feature\Assistant;

use App\Models\Document;
use App\Models\DocumentChunk;
use App\Models\User;
use App\Services\Rag\Answering\AnswerContext;
use App\Services\Rag\Answering\Contracts\ChunkRetriever;
use App\Services\Rag\ChunkMatch;

/**
 * Prépare une page de chat testable sans IA réelle : un compte avec des requêtes offertes, un document
 * prêt et une recherche qui rend toujours le même passage. Le modèle et les embeddings sont les faux
 * fournisseurs de `phpunit.xml` (LLM_PROVIDER=fake, EMBED_PROVIDER=fake).
 */
trait PreparesChat
{
    protected function chatUser(int $free = 5, bool $withReadyDocument = true): User
    {
        $user = User::factory()->create();
        $user->forceFill(['free_requests_left' => $free, 'credits_balance' => 0])->save();

        if ($withReadyDocument) {
            $document = Document::factory()->for($user)->indexed()->create(['title' => 'Note de frais']);
            $chunk = DocumentChunk::factory()->for($document)->create([
                'position' => 0,
                'content' => 'Le plafond des repas est de 25 euros.',
                'end_offset' => 37,
            ]);

            $match = new ChunkMatch($chunk->id, $document->id, $document->title, 0, $chunk->content, 0, 37, null, 0.2);

            $this->app->instance(ChunkRetriever::class, new class([$match]) implements ChunkRetriever
            {
                /** @param list<ChunkMatch> $matches */
                public function __construct(private readonly array $matches) {}

                public function retrieve(AnswerContext $context): array
                {
                    return $this->matches;
                }
            });
        }

        config(['ai.questions.per_minute' => 60]);

        return $user;
    }
}
