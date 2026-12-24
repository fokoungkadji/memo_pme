<?php

namespace Tests\Feature\Rag;

use App\Ai\Contracts\EmbeddingGenerator;
use App\Ai\Data\EmbeddingResult;
use App\Ai\Exceptions\AiProviderUnavailableException;
use App\Ai\Testing\FakeEmbeddingGenerator;
use Closure;
use Throwable;

/**
 * Modèle d'embeddings d'essai : se comporte comme le faux, mais lève une erreur
 * (`$failOnCall`, `$exception`) ou exécute une action (`$onCall`, `$action`) à un
 * appel précis (1 = le premier). Ce n'est pas un fichier de test : aucune classe de test.
 */
final class FailingEmbeddings implements EmbeddingGenerator
{
    private int $calls = 0;

    public function __construct(
        private readonly FakeEmbeddingGenerator $inner,
        private readonly ?int $failOnCall = null,
        private readonly ?Throwable $exception = null,
        private readonly ?int $onCall = null,
        private readonly ?Closure $action = null,
    ) {}

    public function embed(string $text): EmbeddingResult
    {
        return $this->embedMany([$text]);
    }

    public function embedMany(array $texts): EmbeddingResult
    {
        $this->calls++;

        if ($this->failOnCall === $this->calls) {
            throw $this->exception ?? AiProviderUnavailableException::rejected('fake', 400);
        }

        if ($this->onCall === $this->calls && $this->action !== null) {
            ($this->action)();
        }

        return $this->inner->embedMany($texts);
    }

    public function callCount(): int
    {
        return $this->calls;
    }
}
