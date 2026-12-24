<?php

namespace Tests\Feature\Rag\Answering\Fakes;

use App\Services\Rag\Answering\AskQuestion;
use Closure;

/**
 * AskQuestion dont la fonction d'arrêt (fin brutale de PHP) est gardée au lieu d'être
 * enregistrée : le test l'appelle lui-même pour simuler un arrêt au milieu de la réponse.
 */
final class ShutdownCapturingAskQuestion extends AskQuestion
{
    /** @var list<Closure(): void> */
    public array $shutdownCallbacks = [];

    protected function onShutdown(Closure $callback): void
    {
        $this->shutdownCallbacks[] = $callback;
    }
}
