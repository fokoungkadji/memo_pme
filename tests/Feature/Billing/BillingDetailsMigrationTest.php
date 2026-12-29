<?php

namespace Tests\Feature\Billing;

use App\Models\Invoice;
use App\Models\Purchase;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Feature\ChecksSchemaIsRestored;
use Tests\Feature\TruncatesTablesAfterEach;
use Tests\TestCase;

/**
 * La migration de la tâche 23.2 ajoute des colonnes vides : aller et retour, les factures
 * déjà émises ne changent pas d'un octet.
 */
class BillingDetailsMigrationTest extends TestCase
{
    use ChecksSchemaIsRestored;
    use DatabaseTruncation, TruncatesTablesAfterEach;

    private const MIGRATION = 'database/migrations/2026_12_29_180000_add_billing_details_to_users_and_purchases.php';

    protected function tearDown(): void
    {
        Artisan::call('migrate', ['--force' => true]);

        parent::tearDown();
    }

    private function rollBack(): void
    {
        Artisan::call('migrate:rollback', ['--path' => [self::MIGRATION], '--step' => 1000, '--force' => true]);
    }

    public function test_the_migration_goes_back_and_forth_without_touching_issued_invoices(): void
    {
        $invoice = Invoice::factory()->for(Purchase::factory()->for(User::factory()->create()))->create();
        $before = (array) DB::table('invoices')->where('id', $invoice->id)->first();

        $this->rollBack();

        $this->assertFalse(Schema::hasColumn('users', 'billing_street'));
        $this->assertFalse(Schema::hasColumn('purchases', 'billing_snapshot'));
        $this->assertSame($before, (array) DB::table('invoices')->where('id', $invoice->id)->first());

        Artisan::call('migrate', ['--force' => true]);

        $this->assertSame($before, (array) DB::table('invoices')->where('id', $invoice->id)->first());

        foreach (['billing_street', 'billing_postal_code', 'billing_city', 'billing_country', 'billing_company_name', 'billing_siren', 'billing_vat_number'] as $column) {
            $this->assertTrue(collect(Schema::getColumns('users'))->firstWhere('name', $column)['nullable'], $column);
        }
        $this->assertTrue(collect(Schema::getColumns('purchases'))->firstWhere('name', 'billing_snapshot')['nullable']);
        $this->assertSame(1, User::query()->count());
    }
}
