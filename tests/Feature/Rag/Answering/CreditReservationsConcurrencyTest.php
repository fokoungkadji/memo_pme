<?php

namespace Tests\Feature\Rag\Answering;

use App\Exceptions\QuestionAlreadyInProgressException;
use App\Models\User;
use App\Services\CreditReservations;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\DB;
use Tests\Feature\TruncatesTablesAfterEach;
use Tests\TestCase;

/**
 * Double clic : deux réservations simultanées pour le même compte. La base est validée
 * pour de vrai, car une seconde connexion ne verrait pas des données non validées.
 */
class CreditReservationsConcurrencyTest extends TestCase
{
    use DatabaseTruncation, TruncatesTablesAfterEach;

    public function test_a_second_reservation_waits_for_the_first_one_then_sees_it_in_progress(): void
    {
        $user = User::factory()->create();
        $user->forceFill(['free_requests_left' => 5, 'credits_balance' => 0])->save();

        // Première soumission, sur une autre connexion : elle tient le verrou de la ligne
        // `users` et a déjà écrit sa réservation, sans l'avoir encore validée.
        $first = DB::connectUsing('first-click', config('database.connections.'.config('database.default')), true);
        $first->beginTransaction();
        $first->table('users')->where('id', $user->id)->lockForUpdate()->first();
        $first->table('users')->where('id', $user->id)->decrement('free_requests_left');
        $first->table('credit_reservations')->insert([
            'id' => (string) str()->uuid(),
            'user_id' => $user->id,
            'source' => 'free',
            'status' => 'reserved',
            'alive_until' => now()->addSeconds(30),
            'abandon_after' => now()->addSeconds(240),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::statement('SET SESSION innodb_lock_wait_timeout = 1');

        try {
            app(CreditReservations::class)->reserve($user);
            $this->fail('La seconde soumission aurait dû attendre le verrou de la première.');
        } catch (QueryException $exception) {
            $this->assertStringContainsString('Lock wait timeout', $exception->getMessage());
        } finally {
            $first->commit();
            DB::statement('SET SESSION innodb_lock_wait_timeout = 50');
        }

        try {
            app(CreditReservations::class)->reserve($user);
            $this->fail('La seconde soumission aurait dû voir la question en cours.');
        } catch (QuestionAlreadyInProgressException) {
            // attendu
        }

        $this->assertSame(4, $user->fresh()?->free_requests_left);
        $this->assertSame(1, DB::table('credit_reservations')->count());
    }
}
