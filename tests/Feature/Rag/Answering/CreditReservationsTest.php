<?php

namespace Tests\Feature\Rag\Answering;

use App\Enums\CreditSource;
use App\Enums\ReservationStatus;
use App\Exceptions\InsufficientCreditsException;
use App\Exceptions\QuestionAlreadyInProgressException;
use App\Models\CreditReservation;
use App\Models\Subscription;
use App\Models\User;
use App\Services\CreditReservations;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CreditReservationsTest extends TestCase
{
    use RefreshDatabase;

    private CreditReservations $reservations;

    protected function setUp(): void
    {
        parent::setUp();

        $this->reservations = app(CreditReservations::class);
    }

    public function test_reserving_consumes_one_request_and_records_its_source(): void
    {
        $user = $this->userWith(free: 2);

        $reservation = $this->reservations->reserve($user);

        $this->assertSame(CreditSource::Free, $reservation->source);
        $this->assertSame(ReservationStatus::Reserved, $reservation->status);
        $this->assertSame($user->id, $reservation->user_id);
        $this->assertSame(1, $user->fresh()->free_requests_left);
    }

    public function test_reserving_follows_the_order_free_then_subscription_then_credits(): void
    {
        $user = $this->userWith(free: 0, credits: 3);
        Subscription::factory()->for($user)->create(['requests_left' => 1]);

        $first = $this->reservations->reserve($user);
        $this->reservations->confirm($first);
        $second = $this->reservations->reserve($user);

        $this->assertSame(CreditSource::Subscription, $first->source);
        $this->assertSame(CreditSource::Credits, $second->source);
        $this->assertSame(2, $user->fresh()->credits_balance);
    }

    public function test_reserving_without_anything_left_throws_and_records_nothing(): void
    {
        $user = $this->userWith();

        try {
            $this->reservations->reserve($user);
            $this->fail('La réservation aurait dû être refusée.');
        } catch (InsufficientCreditsException $exception) {
            $this->assertSame(__('credits.insufficient'), $exception->getMessage());
        }

        $this->assertDatabaseCount('credit_reservations', 0);
    }

    public function test_a_second_question_while_one_is_in_progress_is_refused_without_consuming(): void
    {
        $user = $this->userWith(free: 5);
        $this->reservations->reserve($user);

        $this->expectException(QuestionAlreadyInProgressException::class);

        try {
            $this->reservations->reserve($user);
        } finally {
            $this->assertSame(4, $user->fresh()->free_requests_left);
            $this->assertDatabaseCount('credit_reservations', 1);
        }
    }

    public function test_a_question_in_progress_on_another_account_does_not_block(): void
    {
        $this->reservations->reserve($this->userWith(free: 1));

        $reservation = $this->reservations->reserve($this->userWith(free: 1));

        $this->assertSame(ReservationStatus::Reserved, $reservation->status);
    }

    public function test_a_settled_question_lets_the_next_one_through(): void
    {
        $user = $this->userWith(free: 5);
        $this->reservations->confirm($this->reservations->reserve($user));
        $this->reservations->refund($this->reservations->reserve($user));

        $this->reservations->reserve($user);

        $this->assertSame(3, $user->fresh()->free_requests_left);
    }

    public function test_a_stale_reservation_no_longer_blocks_the_account(): void
    {
        $user = $this->userWith(free: 5);
        $this->reservations->reserve($user);

        $this->travel(CreditReservations::staleAfterSeconds() + 1)->seconds();
        $this->reservations->reserve($user);

        $this->assertDatabaseCount('credit_reservations', 2);
    }

    public function test_confirming_keeps_the_request_consumed(): void
    {
        $user = $this->userWith(free: 1);
        $reservation = $this->reservations->reserve($user);

        $this->assertTrue($this->reservations->confirm($reservation));

        $this->assertSame(0, $user->fresh()->free_requests_left);
        $this->assertSame(ReservationStatus::Confirmed, $reservation->fresh()->status);
        $this->assertNotNull($reservation->fresh()->settled_at);
    }

    public function test_refunding_gives_the_request_back_to_its_source(): void
    {
        $user = $this->userWith(free: 0, credits: 1);
        $reservation = $this->reservations->reserve($user);

        $this->assertTrue($this->reservations->refund($reservation));

        $this->assertSame(1, $user->fresh()->credits_balance);
        $this->assertSame(0, $user->fresh()->free_requests_left);
        $this->assertSame(ReservationStatus::Refunded, $reservation->fresh()->status);
    }

    public function test_a_refund_never_happens_twice(): void
    {
        $user = $this->userWith(free: 1);
        $reservation = $this->reservations->reserve($user);

        $this->assertTrue($this->reservations->refund($reservation));
        $this->assertFalse($this->reservations->refund($reservation));
        $this->assertFalse($this->reservations->refund($reservation->fresh()));

        $this->assertSame(1, $user->fresh()->free_requests_left);
    }

    public function test_a_stale_copy_of_the_reservation_cannot_refund_again(): void
    {
        $user = $this->userWith(free: 1);
        $reservation = $this->reservations->reserve($user);
        $staleCopy = CreditReservation::query()->findOrFail($reservation->id);

        $this->reservations->refund($reservation);

        $this->assertFalse($this->reservations->refund($staleCopy));
        $this->assertSame(1, $user->fresh()->free_requests_left);
    }

    public function test_a_confirmed_reservation_cannot_be_refunded_and_a_refunded_one_cannot_be_confirmed(): void
    {
        $user = $this->userWith(free: 2);
        $confirmed = $this->reservations->reserve($user);
        $this->reservations->confirm($confirmed);
        $refunded = $this->reservations->reserve($user);
        $this->reservations->refund($refunded);

        $this->assertFalse($this->reservations->refund($confirmed));
        $this->assertFalse($this->reservations->confirm($refunded));

        $this->assertSame(ReservationStatus::Confirmed, $confirmed->fresh()->status);
        $this->assertSame(ReservationStatus::Refunded, $refunded->fresh()->status);
        $this->assertSame(1, $user->fresh()->free_requests_left);
    }

    public function test_releasing_stale_reservations_refunds_only_the_old_ones_still_reserved(): void
    {
        $user = $this->userWith(free: 3);
        $old = $this->reservations->reserve($user);
        $oldConfirmed = CreditReservation::factory()->for($user)->confirmed()->create();

        $this->travel(CreditReservations::staleAfterSeconds() + 1)->seconds();
        $recent = $this->reservations->reserve($user);

        $this->assertSame(1, $this->reservations->releaseStale());
        $this->assertSame(0, $this->reservations->releaseStale());

        $this->assertSame(ReservationStatus::Refunded, $old->fresh()->status);
        $this->assertSame(ReservationStatus::Reserved, $recent->fresh()->status);
        $this->assertSame(ReservationStatus::Confirmed, $oldConfirmed->fresh()->status);
        $this->assertSame(2, $user->fresh()->free_requests_left);
    }

    public function test_releasing_refunds_every_stale_reservation_even_beyond_one_batch(): void
    {
        $user = $this->userWith(free: 0);
        CreditReservation::factory()->for($user)->count(CreditReservations::RELEASE_BATCH_SIZE + 5)->create();

        $this->travel(CreditReservations::staleAfterSeconds() + 1)->seconds();

        $this->assertSame(CreditReservations::RELEASE_BATCH_SIZE + 5, $this->reservations->releaseStale());
        $this->assertSame(CreditReservations::RELEASE_BATCH_SIZE + 5, $user->fresh()->free_requests_left);
        $this->assertSame(0, CreditReservation::query()->where('status', ReservationStatus::Reserved->value)->count());
    }

    public function test_the_stale_delay_covers_the_queue_the_embedding_and_the_generation(): void
    {
        config([
            'ai.queue.max_wait_seconds' => 90,
            'ai.embeddings.timeout' => 60,
            'ai.embeddings.retry.max_attempts' => 3,
            'ai.llm.timeout' => 150,
            'ai.llm.retry.max_attempts' => 2,
        ]);

        $this->assertSame(90 + 60 * 3 + 150 * 2 + CreditReservations::STALE_MARGIN_SECONDS, CreditReservations::staleAfterSeconds());
    }

    public function test_the_stale_releasing_command_reports_how_many_were_refunded(): void
    {
        $user = $this->userWith(free: 1);
        $this->reservations->reserve($user);
        $this->travel(CreditReservations::staleAfterSeconds() + 1)->seconds();

        $this->artisan('ai:release-stale-reservations')
            ->expectsOutputToContain('1 réservation')
            ->assertSuccessful();

        $this->assertSame(1, $user->fresh()->free_requests_left);
    }

    private function userWith(int $free = 0, int $credits = 0): User
    {
        $user = User::factory()->create();
        $user->forceFill(['free_requests_left' => $free, 'credits_balance' => $credits])->save();

        return $user;
    }
}
