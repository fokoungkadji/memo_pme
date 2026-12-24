<?php

namespace Tests\Feature\Ai;

use App\Ai\AiErrorMessage;
use App\Ai\Exceptions\AiQueueTimeoutException;
use App\Ai\Queue\GenerationQueue;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Sleep;
use LogicException;
use Tests\TestCase;

/**
 * File d'attente des questions (OLLAMA_NUM_PARALLEL=1) : une question à la fois, dans
 * l'ordre d'arrivée, avec un délai d'attente maximal et la position dans la file.
 * Le temps est simulé : chaque « attente » avance l'horloge et peut libérer un ticket.
 */
class GenerationQueueTest extends TestCase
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

    public function test_the_first_question_starts_at_once(): void
    {
        $queue = $this->queue();
        $ticket = $queue->enter();
        $positions = [];

        $queue->awaitTurn($ticket, function (int $position) use (&$positions): void {
            $positions[] = $position;
        });

        $this->assertSame([], $positions);
        $this->assertNotNull(DB::table('ai_queue_tickets')->where('id', $ticket->id)->value('started_at'));
        Sleep::assertNeverSlept();
    }

    public function test_questions_are_served_in_order_and_the_position_is_reported(): void
    {
        $queue = $this->queue();
        $first = $queue->enter();
        $queue->awaitTurn($first);
        $second = $queue->enter();
        $third = $queue->enter();

        $this->assertSame(1, $queue->position($first));
        $this->assertSame(2, $queue->position($second));
        $this->assertSame(3, $queue->position($third));

        $sleeps = 0;
        Sleep::whenFakingSleep(function () use (&$sleeps, $queue, $first): void {
            if (++$sleeps === 3) {
                $queue->release($first);
            }
        });

        $positions = [];
        $queue->awaitTurn($second, function (int $position) use (&$positions): void {
            $positions[] = $position;
        });

        $this->assertSame([2, 2, 2], $positions);
        $this->assertSame(1, $queue->position($second));
        $this->assertSame(2, $queue->position($third));
    }

    public function test_the_queue_is_full_when_too_many_questions_are_waiting(): void
    {
        $queue = $this->queue();
        $active = $queue->enter();
        $queue->awaitTurn($active);
        $queue->enter();
        $queue->enter();

        try {
            $queue->enter();
            $this->fail('La file aurait dû être pleine.');
        } catch (AiQueueTimeoutException $exception) {
            $this->assertStringContainsString('2 personnes', $exception->getMessage());
            $this->assertSame('De nombreuses questions sont en cours. Réessayez dans une minute.', AiErrorMessage::for($exception));
        }

        $this->assertSame(3, DB::table('ai_queue_tickets')->count(), 'Un refus ne laisse aucun ticket.');
    }

    public function test_a_place_frees_up_when_a_question_finishes(): void
    {
        $queue = $this->queue();
        $active = $queue->enter();
        $queue->awaitTurn($active);
        $queue->enter();
        $queue->enter();

        $queue->release($active);

        $this->assertSame(3, $queue->position($queue->enter()));
    }

    public function test_waiting_too_long_gives_up_and_leaves_the_queue(): void
    {
        $queue = $this->queue();
        $queue->awaitTurn($queue->enter());
        $waiting = $queue->enter();
        $started = now();

        try {
            $queue->awaitTurn($waiting);
            $this->fail('L’attente aurait dû être abandonnée.');
        } catch (AiQueueTimeoutException $exception) {
            $this->assertStringContainsString('90 s', $exception->getMessage());
        }

        $this->assertLessThanOrEqual(92, $started->diffInSeconds(now(), true));
        $this->assertSame(1, DB::table('ai_queue_tickets')->count());
        $this->assertNull(DB::table('ai_queue_tickets')->where('id', $waiting->id)->first());
    }

    public function test_a_waiting_ticket_whose_process_died_is_ignored(): void
    {
        $queue = $this->queue();
        $dead = $queue->enter();
        Carbon::setTestNow(now()->addSeconds(11));

        $next = $queue->enter();

        $this->assertSame(1, $queue->position($next));
        $this->assertNull(DB::table('ai_queue_tickets')->where('id', $dead->id)->first(), 'Un ticket abandonné est nettoyé.');
    }

    public function test_a_started_question_keeps_its_place_for_as_long_as_the_model_can_answer(): void
    {
        $queue = $this->queue();
        $active = $queue->enter();
        $queue->awaitTurn($active);
        $next = $queue->enter();

        Carbon::setTestNow(now()->addSeconds(120));
        $this->assertSame(2, $queue->position($next), 'La génération peut durer jusqu’au délai du modèle.');

        Carbon::setTestNow(now()->addSeconds(41));
        $this->assertSame(1, $queue->position($next), 'Au-delà (150 s + marge), le ticket est considéré perdu.');
    }

    public function test_touch_keeps_a_long_generation_alive(): void
    {
        $queue = $this->queue();
        $active = $queue->enter();
        $queue->awaitTurn($active);
        $next = $queue->enter();

        Carbon::setTestNow(now()->addSeconds(100));
        $queue->touch($active);
        Carbon::setTestNow(now()->addSeconds(100));

        $this->assertSame(2, $queue->position($next));
    }

    public function test_run_serves_the_callback_and_always_releases_the_ticket(): void
    {
        $queue = $this->queue();

        $this->assertSame('réponse', $queue->run(fn (): string => 'réponse'));
        $this->assertSame(0, DB::table('ai_queue_tickets')->count());

        try {
            $queue->run(function (): never {
                throw new LogicException('Le modèle a échoué.');
            });
        } catch (LogicException) {
        }

        $this->assertSame(0, DB::table('ai_queue_tickets')->count());
    }

    public function test_run_reports_the_position_while_waiting(): void
    {
        $queue = $this->queue();
        $first = $queue->enter();
        $queue->awaitTurn($first);
        Sleep::whenFakingSleep(function () use ($queue, $first): void {
            $queue->release($first);
        });
        $positions = [];

        $result = $queue->run(fn (): string => 'fait', onWaiting: function (int $position) use (&$positions): void {
            $positions[] = $position;
        });

        $this->assertSame('fait', $result);
        $this->assertSame([2], $positions);
    }

    public function test_the_ticket_belongs_to_a_user_and_goes_away_with_the_account(): void
    {
        $user = User::factory()->create();
        $ticket = $this->queue()->enter($user->id);

        $this->assertSame($user->id, (int) DB::table('ai_queue_tickets')->where('id', $ticket->id)->value('user_id'));

        DB::table('users')->where('id', $user->id)->delete();

        $this->assertNull(DB::table('ai_queue_tickets')->where('id', $ticket->id)->value('user_id'));
    }

    public function test_the_ticket_stores_no_question_text(): void
    {
        $columns = DB::getSchemaBuilder()->getColumnListing('ai_queue_tickets');

        $this->assertEqualsCanonicalizing(['id', 'user_id', 'created_at', 'heartbeat_at', 'started_at'], $columns);
    }

    private function queue(): GenerationQueue
    {
        return GenerationQueue::fromConfig();
    }
}
