<?php

/*
 * Processus PHP à tuer au milieu d'une réponse (ProcessKilledMidAnswerTest).
 *
 * Usage : php tests/Fixtures/ask-then-hang.php <identifiant du compte>
 *
 * Pose une vraie question par AskQuestion (réservation, file d'attente, signes de vie) avec
 * un modèle qui envoie un premier mot puis se tait. Écrit « FIRST_WORDS » quand le premier mot
 * est arrivé, puis reste bloqué : le test le tue alors par SIGKILL, comme le noyau quand la
 * mémoire manque. Lit la même base que les tests (variables d'environnement héritées).
 */

use App\Ai\Contracts\TextGenerator;
use App\Ai\Data\GenerationOptions;
use App\Ai\Data\GenerationResult;
use App\Ai\Data\TextChunk;
use App\Models\User;
use App\Services\Rag\Answering\AnswerContext;
use App\Services\Rag\Answering\AskQuestion;
use App\Services\Rag\Answering\Contracts\ChunkRetriever;
use App\Services\Rag\Answering\Events\TextDelta;
use App\Services\Rag\ChunkMatch;
use Illuminate\Contracts\Console\Kernel;

require __DIR__.'/../../vendor/autoload.php';

$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$app->instance(TextGenerator::class, new class implements TextGenerator
{
    public function generate(array $messages, ?GenerationOptions $options = null): GenerationResult
    {
        throw new LogicException('Non utilisé.');
    }

    public function stream(array $messages, ?GenerationOptions $options = null): Generator
    {
        yield new TextChunk('Premier mot');

        // Le modèle se tait : le processus attend ici jusqu'à être tué.
        sleep(120);

        return new GenerationResult('Premier mot', 'hang', 1, 1, 0);
    }
});

// Un passage trouvé d'avance : sans passage, la question est refusée avant le modèle (tâche 20.5).
$app->instance(ChunkRetriever::class, new class implements ChunkRetriever
{
    public function retrieve(AnswerContext $context): array
    {
        return [new ChunkMatch(1, 1, 'Note de frais', 0, 'Le plafond des repas est de 25 euros.', 0, 37, null, 0.2)];
    }
});

$user = User::query()->findOrFail((int) ($argv[1] ?? 0));

foreach (app(AskQuestion::class)->stream($user, 'Question posée avant l’arrêt brutal') as $event) {
    if ($event instanceof TextDelta) {
        fwrite(STDOUT, "FIRST_WORDS\n");
        fflush(STDOUT);
    }
}
