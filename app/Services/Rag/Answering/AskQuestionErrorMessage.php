<?php

namespace App\Services\Rag\Answering;

use App\Ai\AiErrorMessage;
use App\Ai\Exceptions\AiProviderException;
use App\Exceptions\InsufficientCreditsException;
use App\Exceptions\QuestionAlreadyInProgressException;
use App\Exceptions\TooManyQuestionsException;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Le message français à montrer pour toute erreur levée par AskQuestion (tâche 21). Aucun
 * détail technique : une erreur inattendue donne un message générique (le détail va au journal).
 */
final class AskQuestionErrorMessage
{
    public static function for(Throwable $exception): string
    {
        return match (true) {
            $exception instanceof ValidationException => (string) ($exception->errors()[QuestionValidator::FIELD][0] ?? __('assistant.errors.unexpected')),
            $exception instanceof InsufficientCreditsException,
            $exception instanceof QuestionAlreadyInProgressException,
            $exception instanceof TooManyQuestionsException => $exception->getMessage(),
            $exception instanceof AiProviderException => AiErrorMessage::for($exception),
            default => __('assistant.errors.unexpected'),
        };
    }
}
