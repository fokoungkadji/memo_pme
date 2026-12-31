<?php

namespace App\Services\Rag\Answering;

use App\Enums\ActivityAction;
use App\Enums\AnswerOutcome;
use App\Enums\MessageRole;
use App\Enums\MessageStatus;
use App\Models\AiRequest;
use App\Models\Conversation;
use App\Models\Document;
use App\Models\DocumentChunk;
use App\Models\Message;
use App\Models\User;
use App\Services\ActivityLogger;
use App\Services\AiCostResolver;
use App\Support\AiCost;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

/**
 * Enregistre une question et sa réponse : la conversation, les deux messages, les
 * extraits envoyés au modèle (cités ou non), la requête IA et la ligne de journal `ai.request`.
 *
 * Détail : docs/ai.md § 17.
 *
 * Règles de confidentialité :
 * - le texte d'un extrait n'est JAMAIS recopié (titre, numéro, positions et distance seulement) ;
 * - la ligne de journal et les logs ne contiennent ni la question ni la réponse (nombres seulement) ;
 * - le message d'erreur gardé est le message français prévu pour l'utilisateur, sans détail technique.
 *
 * `recordQuestion()` laisse remonter ses erreurs (sans question enregistrée, la chaîne s'arrête et la
 * requête est rendue). `recordAnswer()` ne lève jamais : une panne d'écriture est rapportée par
 * `report()` et ne change ni la réponse montrée, ni le règlement de la requête.
 */
class AnswerRecorder
{
    /**
     * Longueur maximale du titre d'une conversation (tiré de la première question).
     */
    public const int TITLE_MAX_CHARACTERS = 60;

    /**
     * Plafond de la colonne `ai_requests.invalid_citations` (entier de 16 bits).
     */
    private const int MAX_INVALID_CITATIONS = 65_535;

    public function __construct(
        private readonly ActivityLogger $activity,
        private readonly AiCostResolver $costs,
        private readonly PromptTokenEstimator $tokenEstimator,
    ) {}

    /**
     * Crée la conversation si besoin (titre tiré de la question) et enregistre le message de l'utilisateur.
     * `$conversation` doit déjà appartenir à `$user` : le contrôle est fait par AskQuestion.
     */
    public function recordQuestion(User $user, string $question, ?Conversation $conversation = null): RecordedQuestion
    {
        return DB::transaction(function () use ($user, $question, $conversation): RecordedQuestion {
            $conversation ??= $user->conversations()->create(['title' => $this->titleFrom($question)]);
            $message = $conversation->messages()->create(['role' => MessageRole::User, 'content' => $question]);
            $conversation->touch();

            return new RecordedQuestion($conversation, $message);
        });
    }

    /**
     * Enregistre la réponse, ses sources et la requête IA en une transaction, puis écrit le journal.
     * Rend le message de la réponse, ou null si rien n'a pu être écrit (ou si la question n'a pas été enregistrée).
     */
    public function recordAnswer(AnswerProgress $progress, AnswerOutcome $outcome, Citations $citations): ?Message
    {
        if ($progress->conversation === null) {
            return null;
        }

        // Aucun verrou sur les morceaux ni les documents (une réindexation ou une suppression en cours
        // ferait attendre l'enregistrement) : un morceau supprimé entre la lecture et l'écriture fait
        // échouer la clé étrangère, et le deuxième essai relit alors ce qui existe encore.
        $message = null;

        for ($attempt = 1; $message === null && $attempt <= 2; $attempt++) {
            try {
                $message = DB::transaction(fn (): Message => $this->write($progress, $outcome, $citations));
            } catch (Throwable $exception) {
                if ($attempt === 2) {
                    report($exception);

                    return null;
                }
            }
        }

        if ($message === null) {
            return null;
        }

        if ($citations->invalidCount > 0) {
            Log::notice('Citations inventées ignorées.', [
                'message_id' => $message->id,
                'invalid_citations' => $citations->invalidCount,
            ]);
        }

        if ($outcome->calledModel()) {
            $this->activity->record(ActivityAction::AiRequest, $progress->user);
        }

        return $message;
    }

    private function write(AnswerProgress $progress, AnswerOutcome $outcome, Citations $citations): Message
    {
        $conversation = $progress->conversation ?? throw new RuntimeException('Conversation absente.');

        $message = new Message(['role' => MessageRole::Assistant, 'content' => $progress->receivedText]);
        $message->forceFill([
            'status' => MessageStatus::fromOutcome($outcome),
            'error_message' => $this->errorMessageFor($outcome, $progress),
            'credit_reservation_id' => $progress->reservation->id,
        ]);
        $conversation->messages()->save($message);

        if (trim($progress->receivedText) !== '' && $outcome->showsSources()) {
            $this->writeSources($message, $progress, $citations);
        }

        if ($outcome->calledModel()) {
            $this->writeRequest($message, $progress, $outcome, $citations);
        }

        $conversation->touch();

        return $message;
    }

    /**
     * Tous les extraits envoyés au modèle, avec leur numéro et l'indication « cité ». Un morceau ou un
     * document supprimé entre la recherche et l'enregistrement donne une référence vide (jamais une erreur).
     */
    private function writeSources(Message $message, AnswerProgress $progress, Citations $citations): void
    {
        if ($progress->sources === []) {
            return;
        }

        $chunkIds = DocumentChunk::query()
            ->whereIn('id', array_map(fn ($match): int => $match->chunkId, $progress->sources))
            ->pluck('id')
            ->flip();
        $documentIds = Document::query()
            ->whereIn('id', array_map(fn ($match): int => $match->documentId, $progress->sources))
            ->pluck('id')
            ->flip();

        foreach ($progress->sources as $index => $match) {
            $number = $index + 1;

            $message->sources()->forceCreate([
                'document_chunk_id' => $chunkIds->has($match->chunkId) ? $match->chunkId : null,
                'document_id' => $documentIds->has($match->documentId) ? $match->documentId : null,
                'document_title' => $match->documentTitle,
                'citation_number' => $number,
                'cited' => in_array($number, $citations->numbers, true),
                'start_offset' => $match->startOffset,
                'end_offset' => $match->endOffset,
                'score' => $match->distance,
            ]);
        }
    }

    private function writeRequest(Message $message, AnswerProgress $progress, AnswerOutcome $outcome, Citations $citations): void
    {
        $generation = $progress->generation;
        $model = $generation->model ?? (config('ai.llm.model') ?: 'inconnu');
        $cost = $this->costFor($progress, $model);

        $request = new AiRequest;
        $request->forceFill([
            'user_id' => $progress->user->id,
            'message_id' => $message->id,
            'model' => $model,
            'input_tokens' => $generation?->inputTokens,
            'output_tokens' => $generation?->outputTokens,
            'estimated_cost_micros' => $cost?->micros,
            'cost_status' => $cost?->status,
            'ai_pricing_id' => $cost?->pricingId,
            'status' => $outcome,
            'duration_ms' => $progress->durationMilliseconds(),
            'first_token_ms' => $progress->firstTextMilliseconds(),
            'invalid_citations' => min($citations->invalidCount, self::MAX_INVALID_CITATIONS),
        ])->save();
    }

    /**
     * Le coût de la génération au prix en vigueur À CET INSTANT (docs/ai.md § 26) : enregistré avec la
     * réponse, il ne change plus quand la grille change. Les colonnes `input_tokens` et `output_tokens`
     * ne contiennent que des tokens lus dans la réponse de l'API ; quand elle n'en a pas donné mais que
     * du texte est arrivé (réponse arrêtée ou coupée), le coût est estimé avec le prompt envoyé et le
     * texte reçu, et marqué « estimé ». Sans texte, pas d'estimation. Une panne du calcul est rapportée
     * et laisse le coût vide : elle ne fait jamais perdre la réponse.
     */
    private function costFor(AnswerProgress $progress, string $model): ?AiCost
    {
        try {
            $hasText = trim($progress->receivedText) !== '';

            return $this->costs->resolve(
                $model,
                now(),
                $progress->generation?->inputTokens,
                $progress->generation?->outputTokens,
                $hasText ? $progress->promptTokens : null,
                $hasText ? $this->tokenEstimator->forText($progress->receivedText) : null,
            );
        } catch (Throwable $exception) {
            report($exception);

            return null;
        }
    }

    /**
     * Le message français à montrer pour une réponse sans texte utilisable ou interrompue. Jamais de
     * détail technique : AskQuestionErrorMessage choisit le texte de l'erreur.
     */
    private function errorMessageFor(AnswerOutcome $outcome, AnswerProgress $progress): ?string
    {
        return match ($outcome) {
            AnswerOutcome::EmptyAnswer => __('assistant.errors.empty_answer'),
            AnswerOutcome::Failed, AnswerOutcome::Interrupted => $progress->failure === null
                ? __('assistant.errors.unexpected')
                : AskQuestionErrorMessage::for($progress->failure),
            AnswerOutcome::Answered, AnswerOutcome::StoppedBeforeText, AnswerOutcome::StoppedAfterText, AnswerOutcome::NotFound, AnswerOutcome::NoSources => null,
        };
    }

    /**
     * Titre tiré de la question : espaces ramenés à un seul, coupé à un mot entier au-delà de
     * TITLE_MAX_CHARACTERS caractères, avec une ellipse. Aucun appel au modèle.
     */
    private function titleFrom(string $question): string
    {
        $flat = trim((string) preg_replace('/\s+/u', ' ', $question));

        if (mb_strlen($flat) <= self::TITLE_MAX_CHARACTERS) {
            return $flat;
        }

        $cut = mb_substr($flat, 0, self::TITLE_MAX_CHARACTERS);
        $lastSpace = mb_strrpos($cut, ' ');
        $words = $lastSpace === false ? $cut : mb_substr($cut, 0, $lastSpace);

        // Par caractères, pas par octets : rtrim() avec « \u{00A0} » (C2 A0) coupait l'octet A0 de « à » (C3 A0).
        return (preg_replace('/[\s,;:.\-]+$/u', '', $words) ?? $words).'…';
    }
}
