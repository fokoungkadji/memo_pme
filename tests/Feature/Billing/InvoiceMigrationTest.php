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
 * La migration de la tâche 16 doit passer même si `invoices` contient déjà des lignes : la base est
 * validée pour de vrai (les modifications de structure ne se défont pas avec une transaction de test).
 */
class InvoiceMigrationTest extends TestCase
{
    use ChecksSchemaIsRestored;
    use DatabaseTruncation, TruncatesTablesAfterEach;

    private const SNAPSHOT_MIGRATION = 'database/migrations/2026_12_23_004436_add_snapshot_and_sequence_to_invoices.php';

    private const SUBJECT_MIGRATION = 'database/migrations/2026_12_23_005147_allow_invoice_subjects_in_activity_logs.php';

    /**
     * Migrations plus récentes de la même colonne (`activity_logs.subject_type`) : sans les annuler aussi,
     * rejouer la précédente retire leurs valeurs, et le journal refuse ces lignes dans les tests suivants.
     */
    private const LATER_SUBJECT_MIGRATIONS = [
        'database/migrations/2026_12_29_150000_allow_ai_pricing_subjects_in_activity_logs.php',
        'database/migrations/2026_12_27_164559_allow_conversation_subjects_in_activity_logs.php',
    ];

    /**
     * Remet la base à jour même si le test a échoué en route ; TruncatesTablesAfterEach la vide
     * ensuite (les tests suivants s'appuient sur une transaction annulée).
     */
    protected function tearDown(): void
    {
        Artisan::call('migrate', ['--force' => true]);

        parent::tearDown();
    }

    private function rollBackInvoiceMigrations(): void
    {
        Artisan::call('migrate:rollback', [
            '--path' => [...self::LATER_SUBJECT_MIGRATIONS, self::SUBJECT_MIGRATION, self::SNAPSHOT_MIGRATION],
            '--step' => 1000,
            '--force' => true,
        ]);

        $this->assertFalse(Schema::hasColumn('invoices', 'data'));
    }

    public function test_an_invoice_that_already_exists_is_filled_from_its_purchase(): void
    {
        $this->rollBackInvoiceMigrations();

        $user = User::factory()->create(['name' => 'Alice Martin', 'email' => 'alice@example.test']);
        $purchase = Purchase::factory()->for($user)->create(['amount_cents' => 1490, 'label' => 'Pack de 200 requêtes', 'paid_at' => '2026-12-20 09:00:00']);
        DB::table('invoices')->insert([
            'purchase_id' => $purchase->id,
            'number' => 'MEMO-2026-000007',
            'issued_at' => '2026-12-20 09:00:05',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        Artisan::call('migrate', ['--force' => true]);

        $invoice = Invoice::query()->where('number', 'MEMO-2026-000007')->firstOrFail();
        $data = $invoice->invoiceData();

        $this->assertSame(1490, $invoice->total_cents);
        $this->assertSame(1242, $invoice->subtotal_cents);
        $this->assertSame(248, $invoice->vat_cents);
        $this->assertSame(2000, $invoice->vat_rate_bp);
        $this->assertSame('MEMO-2026-000007', $data->number);
        $this->assertSame('Alice Martin', $data->customerName);
        $this->assertSame('Pack de 200 requêtes', $data->designation);
        $this->assertSame(1490, $data->amounts->totalCents);
    }

    public function test_an_existing_invoice_whose_buyer_was_deleted_is_still_filled(): void
    {
        $this->rollBackInvoiceMigrations();

        $purchase = Purchase::factory()->for(User::factory()->create())->create(['paid_at' => '2026-12-20 09:00:00']);
        DB::table('invoices')->insert([
            'purchase_id' => $purchase->id,
            'number' => 'MEMO-2026-000001',
            'issued_at' => '2026-12-20 09:00:05',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('purchases')->where('id', $purchase->id)->update(['user_id' => null]);

        Artisan::call('migrate', ['--force' => true]);

        $this->assertSame('Compte supprimé', Invoice::query()->firstOrFail()->invoiceData()->customerName);
    }

    public function test_the_new_columns_are_required_once_the_migration_has_run(): void
    {
        $this->assertFalse(collect(Schema::getColumns('invoices'))->firstWhere('name', 'data')['nullable']);
        $this->assertFalse(collect(Schema::getColumns('invoices'))->firstWhere('name', 'total_cents')['nullable']);
    }
}
