<?php

declare(strict_types=1);

namespace Scripts\RagEval;

use App\Models\Document;
use App\Models\User;
use App\Services\Rag\Answering\AskQuestion;
use App\Services\Rag\Answering\CitationParser;
use App\Services\Rag\Answering\Events\TextDelta;
use Throwable;

/**
 * Pose une question par la VRAIE chaîne AskQuestion (validation, réservation, recherche, prompt,
 * génération, citations, « je ne trouve pas », enregistrement) et rend ce qu'on a observé (tâche 20.6).
 *
 * Le chronomètre démarre AVANT stream() (la requête part dès l'appel). Le premier mot est le premier
 * TextDelta, donc le premier texte DIFFUSÉ (un début retenu parce qu'il pourrait devenir « je ne trouve
 * pas » ne compte pas). Une exception (panne du modèle, limite) donne un essai en échec, jamais un arrêt.
 */
final readonly class EndToEndRunner
{
    public function __construct(
        private AskQuestion $askQuestion,
        private CitationParser $citationParser = new CitationParser,
    ) {}

    public function run(User $user, Question $question, int $run): Trial
    {
        $started = hrtime(true);
        $firstWordMs = null;

        try {
            $stream = $this->askQuestion->stream($user, $question->text);

            foreach ($stream as $event) {
                if ($event instanceof TextDelta) {
                    $firstWordMs ??= self::elapsedMs($started);
                }
            }

            $context = $stream->getReturn();
        } catch (Throwable $exception) {
            return new Trial($question->id, $run, '', null, [], [], 0, $firstWordMs, self::elapsedMs($started), $exception::class);
        }

        $names = Document::query()
            ->whereIn('id', array_map(fn ($match): int => $match->documentId, $context->sources))
            ->pluck('original_name', 'id');
        $sources = array_map(fn ($match): string => (string) ($names[$match->documentId] ?? $match->documentTitle), $context->sources);
        $citations = $this->citationParser->parse($context->answerText, count($sources));

        return new Trial(
            $question->id,
            $run,
            $context->answerText,
            $context->outcome?->value,
            $sources,
            $citations->numbers,
            $citations->invalidCount,
            $firstWordMs,
            self::elapsedMs($started),
        );
    }

    private static function elapsedMs(int $started): int
    {
        return intdiv(hrtime(true) - $started, 1_000_000);
    }
}
