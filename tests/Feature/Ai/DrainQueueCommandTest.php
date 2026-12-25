<?php

namespace Tests\Feature\Ai;

use App\Ai\AiErrorMessage;
use App\Ai\Exceptions\AiQueueTimeoutException;
use App\Ai\Queue\GenerationQueue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Sleep;
use Tests\TestCase;

/**
 * Vidage de la file avant le rechargement de PHP-FPM au déploiement (memo-deploy) : les
 * nouvelles questions sont refusées, les questions en cours vont au bout, puis la file rouvre.
 */
class DrainQueueCommandTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        Carbon::setTestNow('2026-12-24 10:00:00');
        Sleep::fake(syncWithCarbon: true);
        Config::set('ai.llm.timeout', 150);
        Config::set('ai.queue', ['max_waiting' => 2, 'max_wait_seconds' => 90, 'poll_ms' => 1000, 'stale_seconds' => 10]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        Sleep::fake(false);

        parent::tearDown();
    }

    public function test_an_empty_queue_is_drained_at_once_and_new_questions_are_refused(): void
    {
        $this->artisan('ai:drain')
            ->expectsOutputToContain('File vide')
            ->assertSuccessful();

        $this->assertTrue(GenerationQueue::fromConfig()->isDraining());
        $this->expectExceptionObject(AiQueueTimeoutException::draining());

        GenerationQueue::fromConfig()->enter();
    }

    public function test_the_command_waits_for_the_questions_in_progress_to_finish(): void
    {
        $queue = GenerationQueue::fromConfig();
        $running = $queue->enter();
        $queue->awaitTurn($running);
        $waits = 0;
        Sleep::whenFakingSleep(function () use ($queue, $running, &$waits): void {
            if (++$waits === 20) {
                $queue->release($running);
            }
        });

        $this->artisan('ai:drain', ['--wait' => 180])
            ->expectsOutputToContain('File vide après 20 s')
            ->assertSuccessful();
    }

    public function test_the_command_gives_up_after_its_delay_without_failing_the_deployment(): void
    {
        $queue = GenerationQueue::fromConfig();
        $running = $queue->enter();
        $queue->awaitTurn($running);
        Sleep::whenFakingSleep(fn () => $queue->touch($running));

        $this->artisan('ai:drain', ['--wait' => 30])
            ->expectsOutputToContain('1 question encore en cours après 30 s')
            ->assertSuccessful();
    }

    public function test_the_drain_waits_for_a_question_that_is_taking_its_place(): void
    {
        $taking = Cache::lock('ai-queue:enter', 10);
        $this->assertTrue($taking->get());
        $before = now();

        GenerationQueue::fromConfig()->startDraining(30);

        $this->assertTrue(GenerationQueue::fromConfig()->isDraining());
        $this->assertGreaterThanOrEqual(10, (int) $before->diffInSeconds(now()), 'Le drapeau n’est posé qu’une fois la prise de place terminée.');
    }

    public function test_release_reopens_the_queue(): void
    {
        $this->artisan('ai:drain')->assertSuccessful();

        $this->artisan('ai:drain', ['--release' => true])
            ->expectsOutputToContain('File rouverte')
            ->assertSuccessful();

        $queue = GenerationQueue::fromConfig();
        $this->assertFalse($queue->isDraining());
        $this->assertSame(1, $queue->position($queue->enter()));
    }

    public function test_a_forgotten_drain_reopens_the_queue_by_itself(): void
    {
        $this->artisan('ai:drain', ['--wait' => 30])->assertSuccessful();

        Carbon::setTestNow(now()->addSeconds(30 + GenerationQueue::DRAIN_FLAG_MARGIN_SECONDS + 1));

        $this->assertFalse(GenerationQueue::fromConfig()->isDraining());
    }

    public function test_a_question_refused_during_a_drain_gets_the_queue_message(): void
    {
        $this->assertSame(__('ai.errors.queue'), AiErrorMessage::for(AiQueueTimeoutException::draining()));
        $this->assertSame('draining', AiQueueTimeoutException::draining()->reason);
    }
}
