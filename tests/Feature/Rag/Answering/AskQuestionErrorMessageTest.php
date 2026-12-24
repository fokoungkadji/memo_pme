<?php

namespace Tests\Feature\Rag\Answering;

use App\Ai\AiErrorMessage;
use App\Ai\Exceptions\AiQueueTimeoutException;
use App\Ai\Exceptions\AiTimeoutException;
use App\Exceptions\InsufficientCreditsException;
use App\Exceptions\QuestionAlreadyInProgressException;
use App\Exceptions\TooManyQuestionsException;
use App\Services\Rag\Answering\AskQuestionErrorMessage;
use App\Services\Rag\Answering\QuestionValidator;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Tests\TestCase;

class AskQuestionErrorMessageTest extends TestCase
{
    public function test_each_refusal_has_its_french_message(): void
    {
        $this->assertSame(__('credits.insufficient'), AskQuestionErrorMessage::for(new InsufficientCreditsException));
        $this->assertSame(__('assistant.errors.in_progress'), AskQuestionErrorMessage::for(new QuestionAlreadyInProgressException));
        $this->assertSame((new TooManyQuestionsException(30))->getMessage(), AskQuestionErrorMessage::for(new TooManyQuestionsException(30)));
        $this->assertSame(
            __('assistant.question.empty'),
            AskQuestionErrorMessage::for(ValidationException::withMessages([QuestionValidator::FIELD => __('assistant.question.empty')])),
        );
    }

    public function test_ai_errors_use_the_messages_of_the_ai_layer(): void
    {
        $timeout = AiTimeoutException::totalDurationExceeded('ollama');
        $queue = AiQueueTimeoutException::full(2);

        $this->assertSame(AiErrorMessage::for($timeout), AskQuestionErrorMessage::for($timeout));
        $this->assertSame(__('ai.errors.queue'), AskQuestionErrorMessage::for($queue));
    }

    public function test_an_unexpected_error_never_shows_its_technical_message(): void
    {
        $message = AskQuestionErrorMessage::for(new RuntimeException('SQLSTATE[HY000] connexion refusée'));

        $this->assertSame(__('assistant.errors.unexpected'), $message);
        $this->assertStringNotContainsString('SQLSTATE', $message);
    }

    public function test_the_delay_of_the_rate_limit_is_written_in_words(): void
    {
        $this->assertStringEndsWith('Réessayez dans 1 minute et 5 secondes.', (new TooManyQuestionsException(65))->getMessage());
    }
}
