<?php

namespace Tests\Feature\Ai;

use App\Ai\AiErrorMessage;
use App\Ai\Exceptions\AiQueueTimeoutException;
use App\Ai\Queue\GenerationQueue;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Sleep;
use LogicException;
use Tests\Fixtures\ScriptedTextGenerator;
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

    public function test_a_stream_keeps_its_place_until_it_has_been_read_to_the_end(): void
    {
        $queue = $this->queue();
        $model = new ScriptedTextGenerator(['a', 'b', 'c']);

        $stream = $queue->run(fn () => $model->stream([]));

        $this->assertSame(1, DB::table('ai_queue_tickets')->count(), 'Le flux n’est pas lu : la place reste prise.');
        $this->assertSame(2, $queue->position($queue->enter()), 'Une autre question attend derrière.');
        DB::table('ai_queue_tickets')->where('started_at', null)->delete();

        foreach ($stream as $chunk) {
            $this->assertSame(1, DB::table('ai_queue_tickets')->count());
        }

        $this->assertSame(0, DB::table('ai_queue_tickets')->count(), 'La place est rendue à la fin du flux.');
        $this->assertSame('abc', $stream->getReturn()->text);
    }

    public function test_a_stream_that_is_abandoned_or_fails_gives_its_place_back(): void
    {
        $queue = $this->queue();

        $abandoned = $queue->run(fn () => (new ScriptedTextGenerator(['a', 'b']))->stream([]));
        foreach ($abandoned as $chunk) {
            break;
        }
        unset($abandoned);
        $this->assertSame(0, DB::table('ai_queue_tickets')->count());

        $failing = $queue->run(fn () => (new ScriptedTextGenerator(['a'], new LogicException('coupé')))->stream([]));
        try {
            iterator_to_array($failing, false);
        } catch (LogicException) {
        }
        $this->assertSame(0, DB::table('ai_queue_tickets')->count());
    }

    public function test_each_chunk_of_a_stream_gives_a_sign_of_life(): void
    {
        $queue = $this->queue();
        $stream = $queue->run(fn () => (new ScriptedTextGenerator(['a', 'b']))->stream([]));
        $first = DB::table('ai_queue_tickets')->value('heartbeat_at');

        Carbon::setTestNow(now()->addSeconds(100));
        $stream->current();
        $stream->next();

        $this->assertNotSame($first, DB::table('ai_queue_tickets')->value('heartbeat_at'));
    }

    public function test_a_stream_that_stops_after_its_first_words_loses_its_place_after_a_short_delay(): void
    {
        $queue = $this->queue();
        $stream = $queue->run(fn () => (new ScriptedTextGenerator(['a', 'b']))->stream([]));
        $stream->current();
        $next = $queue->enter();

        Carbon::setTestNow(now()->addSeconds(59));
        $this->assertSame(2, $queue->position($next), 'Le texte arrive encore : la place est gardée.');

        Carbon::setTestNow(now()->addSeconds(2));
        $this->assertSame(1, $queue->position($next), 'Processus mort au milieu de la réponse : la file repart sans attendre le délai du modèle.');
    }

    public function test_a_question_waiting_for_its_first_words_keeps_the_long_delay(): void
    {
        $queue = $this->queue();
        $queue->run(fn () => (new ScriptedTextGenerator(['a']))->stream([]));
        $next = $queue->enter();

        Carbon::setTestNow(now()->addSeconds(120));

        $this->assertSame(2, $queue->position($next), 'Avant le premier mot, le modèle peut se taire jusqu’à son délai.');
    }

    public function test_a_place_lost_while_waiting_is_reported_as_lost_not_as_a_long_wait(): void
    {
        $queue = $this->queue();
        $queue->awaitTurn($queue->enter());
        $waiting = $queue->enter();
        DB::table('ai_queue_tickets')->where('id', $waiting->id)->delete();

        try {
            $queue->awaitTurn($waiting);
            $this->fail('La place perdue aurait dû être signalée.');
        } catch (AiQueueTimeoutException $exception) {
            $this->assertStringContainsString('perdue', $exception->getMessage());
            $this->assertStringNotContainsString('90 s', $exception->getMessage());
        }
    }

    public function test_a_turn_is_not_taken_with_a_ticket_that_was_purged(): void
    {
        $queue = $this->queue();
        $ticket = $queue->enter();
        DB::table('ai_queue_tickets')->where('id', $ticket->id)->delete();

        $this->expectException(AiQueueTimeoutException::class);

        $queue->awaitTurn($ticket);
    }

    public function test_a_contended_lock_is_not_reported_as_a_full_queue(): void
    {
        $queue = $this->queue();
        $lock = Cache::lock('ai-queue:enter', 60);
        $this->assertTrue($lock->get());

        try {
            $queue->enter();
            $this->fail('Le verrou occupé aurait dû faire échouer la prise de place.');
        } catch (AiQueueTimeoutException $exception) {
            $this->assertStringNotContainsString('pleine', $exception->getMessage());
            $this->assertStringContainsString('verrou', $exception->getMessage());
        } finally {
            $lock->release();
        }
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

        $this->assertEqualsCanonicalizing(['id', 'user_id', 'created_at', 'heartbeat_at', 'started_at', 'streaming_at'], $columns);
    }

    public function test_the_snapshot_counts_running_and_waiting_questions_without_changing_the_queue(): void
    {
        $queue = $this->queue();

        $this->assertSame(['running' => 0, 'waiting' => 0], $queue->snapshot());

        $first = $queue->enter();
        $queue->awaitTurn($first);
        $queue->enter();
        $queue->enter();

        $this->assertSame(['running' => 1, 'waiting' => 2], $queue->snapshot());
        $this->assertSame(3, DB::table('ai_queue_tickets')->count());
    }

    public function test_the_snapshot_ignores_abandoned_tickets_and_does_not_delete_them(): void
    {
        $queue = $this->queue();
        $queue->enter();
        Carbon::setTestNow('2026-12-24 10:01:00');

        $this->assertSame(['running' => 0, 'waiting' => 0], $queue->snapshot());
        $this->assertSame(1, DB::table('ai_queue_tickets')->count());
    }

    public function test_a_full_queue_is_logged_as_a_warning(): void
    {
        $logged = $this->listenToLogs();
        $queue = $this->queue();
        $queue->awaitTurn($queue->enter());
        $queue->enter();
        $queue->enter();

        try {
            $queue->enter(userId: null);
        } catch (AiQueueTimeoutException) {
        }

        $this->assertQueueRefusalLogged($logged, 'full');
    }

    public function test_a_question_refused_during_a_deployment_is_logged_as_a_warning(): void
    {
        $logged = $this->listenToLogs();
        $queue = $this->queue();
        $queue->startDraining(30);

        try {
            $queue->enter();
            $this->fail('La file est fermée pendant le vidage.');
        } catch (AiQueueTimeoutException $exception) {
            $this->assertSame('draining', $exception->reason);
        }

        $this->assertSame(0, DB::table('ai_queue_tickets')->count());
        $this->assertQueueRefusalLogged($logged, 'draining');
    }

    public function test_a_wait_that_is_too_long_is_logged_as_a_warning(): void
    {
        $logged = $this->listenToLogs();
        $queue = $this->queue();
        $queue->awaitTurn($queue->enter());

        try {
            $queue->awaitTurn($queue->enter());
        } catch (AiQueueTimeoutException) {
        }

        $this->assertQueueRefusalLogged($logged, 'waited_too_long');
        $this->assertGreaterThanOrEqual(0, $logged->events[0]->context['duration_ms']);
    }

    public function test_a_lost_place_is_logged_as_a_warning(): void
    {
        $logged = $this->listenToLogs();
        $queue = $this->queue();
        $ticket = $queue->enter();
        $queue->release($ticket);

        try {
            $queue->awaitTurn($ticket);
        } catch (AiQueueTimeoutException) {
        }

        $this->assertQueueRefusalLogged($logged, 'lost_place');
    }

    public function test_a_contended_lock_is_logged_as_a_warning(): void
    {
        $logged = $this->listenToLogs();
        $lock = Cache::lock('ai-queue:enter', 60);
        $lock->get();

        try {
            $this->queue()->enter();
        } catch (AiQueueTimeoutException) {
        } finally {
            $lock->release();
        }

        $this->assertQueueRefusalLogged($logged, 'lock_contended');
    }

    public function test_a_question_served_normally_logs_nothing(): void
    {
        $logged = $this->listenToLogs();

        $this->queue()->run(fn (): string => 'ok');

        $this->assertSame([], $logged->events);
    }

    private function listenToLogs(): object
    {
        $logged = new class
        {
            /** @var list<MessageLogged> */
            public array $events = [];
        };
        Event::listen(MessageLogged::class, function (MessageLogged $event) use ($logged): void {
            $logged->events[] = $event;
        });

        return $logged;
    }

    private function assertQueueRefusalLogged(object $logged, string $reason): void
    {
        $this->assertCount(1, $logged->events);
        $event = $logged->events[0];
        $this->assertSame('warning', $event->level);
        $this->assertSame('Appel à l’IA échoué.', $event->message);
        $this->assertSame('queue', $event->context['operation']);
        $this->assertSame('queue_timeout', $event->context['error']);
        $this->assertSame($reason, $event->context['reason']);
        $this->assertSame(config('ai.llm.model'), $event->context['model']);
    }

    private function queue(): GenerationQueue
    {
        return GenerationQueue::fromConfig();
    }
}
