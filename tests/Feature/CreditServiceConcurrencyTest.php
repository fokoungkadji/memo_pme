<?php

namespace Tests\Feature;

use App\Enums\CreditSource;
use App\Models\User;
use App\Services\CreditService;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Deux requêtes simultanées : la base est validée pour de vrai (pas de transaction de test),
 * car une seconde connexion ne verrait pas des données non validées.
 */
class CreditServiceConcurrencyTest extends TestCase
{
    use DatabaseTruncation, TruncatesTablesAfterEach;

    public function test_a_second_consumption_waits_for_the_lock_held_on_the_user_row(): void
    {
        $user = User::factory()->create();
        $user->forceFill(['free_requests_left' => 0, 'credits_balance' => 1])->save();

        $holder = DB::connectUsing('lock-holder', config('database.connections.'.config('database.default')), true);
        $holder->beginTransaction();
        $holder->table('users')->where('id', $user->id)->lockForUpdate()->first();

        DB::statement('SET SESSION innodb_lock_wait_timeout = 1');

        try {
            app(CreditService::class)->consumeRequest($user);
            $this->fail('La consommation aurait dû attendre le verrou de la ligne.');
        } catch (QueryException $exception) {
            $this->assertStringContainsString('Lock wait timeout', $exception->getMessage());
        } finally {
            $holder->rollBack();
            DB::statement('SET SESSION innodb_lock_wait_timeout = 50');
        }

        $this->assertSame(1, $user->fresh()->credits_balance);
        $this->assertSame(CreditSource::Credits, app(CreditService::class)->consumeRequest($user));
        $this->assertSame(0, $user->fresh()->credits_balance);
    }
}
