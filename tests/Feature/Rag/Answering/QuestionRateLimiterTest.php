<?php

namespace Tests\Feature\Rag\Answering;

use App\Exceptions\TooManyQuestionsException;
use App\Models\User;
use App\Services\Rag\Answering\QuestionRateLimiter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class QuestionRateLimiterTest extends TestCase
{
    use RefreshDatabase;

    public function test_questions_beyond_the_limit_per_minute_are_refused_with_the_delay(): void
    {
        config(['ai.questions.per_minute' => 2]);
        $user = User::factory()->create();
        $limiter = app(QuestionRateLimiter::class);

        $limiter->hit($user);
        $limiter->hit($user);

        try {
            $limiter->hit($user);
            $this->fail('La troisième question aurait dû être refusée.');
        } catch (TooManyQuestionsException $exception) {
            $this->assertGreaterThan(0, $exception->retryAfterSeconds);
            $this->assertLessThanOrEqual(60, $exception->retryAfterSeconds);
            $this->assertStringStartsWith('Vous avez posé beaucoup de questions', $exception->getMessage());
            $this->assertStringContainsString('Réessayez dans', $exception->getMessage());
        }
    }

    public function test_the_limit_is_counted_per_user(): void
    {
        config(['ai.questions.per_minute' => 1]);
        $limiter = app(QuestionRateLimiter::class);

        $limiter->hit(User::factory()->create());
        $limiter->hit(User::factory()->create());

        $this->expectNotToPerformAssertions();
    }

    public function test_the_limit_is_lifted_after_a_minute(): void
    {
        config(['ai.questions.per_minute' => 1]);
        $user = User::factory()->create();
        $limiter = app(QuestionRateLimiter::class);
        $limiter->hit($user);

        $this->travel(61)->seconds();
        $limiter->hit($user);

        $this->expectNotToPerformAssertions();
    }
}
