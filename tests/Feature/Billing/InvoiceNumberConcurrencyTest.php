<?php

namespace Tests\Feature\Billing;

use App\Models\Purchase;
use App\Models\User;
use App\Services\InvoiceService;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Deux factures émises en même temps : la base est validée pour de vrai (pas de transaction
 * de test), sinon une seconde connexion ne verrait pas le compteur de la première.
 */
class InvoiceNumberConcurrencyTest extends TestCase
{
    use DatabaseTruncation;

    /**
     * Ces tests valident leurs données pour de vrai : sans nettoyage, les tests suivants (qui
     * s'appuient sur une transaction annulée) trouveraient des achats et un compteur déjà remplis.
     */
    protected function tearDown(): void
    {
        Schema::disableForeignKeyConstraints();

        foreach (Schema::getTableListing(schemaQualified: false) as $table) {
            if ($table !== 'migrations') {
                DB::table($table)->truncate();
            }
        }

        Schema::enableForeignKeyConstraints();

        parent::tearDown();
    }

    public function test_a_second_issue_waits_for_the_counter_lock_and_a_rolled_back_first_one_loses_no_number(): void
    {
        $this->travelTo('2026-12-23 10:00:00');
        $purchase = Purchase::factory()->for(User::factory()->create())->create();

        // Première émission en cours : elle tient le verrou du compteur de 2026 (transaction ouverte).
        $holder = DB::connectUsing('invoice-lock-holder', config('database.connections.'.config('database.default')), true);
        $holder->beginTransaction();
        $holder->statement('INSERT INTO invoice_sequences (year, last_number) VALUES (2026, 1) ON DUPLICATE KEY UPDATE last_number = last_number + 1');

        DB::statement('SET SESSION innodb_lock_wait_timeout = 1');

        try {
            app(InvoiceService::class)->issue($purchase);
            $this->fail('La deuxième émission aurait dû attendre le verrou du compteur.');
        } catch (QueryException $exception) {
            $this->assertStringContainsString('Lock wait timeout', $exception->getMessage());
        } finally {
            $holder->rollBack();
            DB::statement('SET SESSION innodb_lock_wait_timeout = 50');
        }

        // La première émission a échoué : son compteur est annulé, le numéro 1 n'est pas perdu.
        $invoice = app(InvoiceService::class)->issue($purchase);

        $this->assertSame('MEMO-2026-000001', $invoice?->number);
        $this->assertSame(1, (int) DB::table('invoice_sequences')->where('year', 2026)->value('last_number'));
    }

    public function test_two_purchases_issued_one_after_the_other_get_distinct_consecutive_numbers_in_the_database(): void
    {
        $this->travelTo('2026-12-23 10:00:00');
        $first = Purchase::factory()->for(User::factory()->create())->create();
        $second = Purchase::factory()->for(User::factory()->create())->create();

        $numbers = [
            app(InvoiceService::class)->issue($first)?->number,
            app(InvoiceService::class)->issue($second)?->number,
        ];

        $this->assertSame(['MEMO-2026-000001', 'MEMO-2026-000002'], $numbers);
        $this->assertSame(2, DB::table('invoices')->distinct()->count('number'));
    }
}
