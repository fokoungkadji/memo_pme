<?php

namespace Tests\Feature\Ai\Costs;

use App\Enums\AiCostStatus;
use App\Models\AiPricing;
use App\Models\AiRequest;
use App\Services\AiPriceList;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Feature\ChecksSchemaIsRestored;
use Tests\Feature\TruncatesTablesAfterEach;
use Tests\TestCase;

/**
 * Les deux migrations de la tâche 22.1 s'annulent puis se rejouent sans erreur, même avec des lignes déjà
 * écrites, et la grille initiale arrive avec la migration (aucune écriture à la main en production). La
 * structure change vraiment : DatabaseTruncation, comme AnswerRecordingMigrationTest.
 */
class AiPricingMigrationTest extends TestCase
{
    use ChecksSchemaIsRestored;
    use DatabaseTruncation, TruncatesTablesAfterEach;

    private const MIGRATIONS = [
        'database/migrations/2026_12_29_160000_drop_estimated_cost_from_ai_requests_table.php',
        'database/migrations/2026_12_28_002820_add_cost_to_ai_requests_table.php',
        'database/migrations/2026_12_28_002819_rebuild_ai_pricing_table.php',
    ];

    /**
     * Remet la base à jour même si le test a échoué en route.
     */
    protected function tearDown(): void
    {
        Artisan::call('migrate', ['--force' => true]);

        parent::tearDown();
    }

    public function test_the_migrations_roll_back_and_replay_without_losing_the_request_rows(): void
    {
        AiPricing::factory()->create(['model' => 'llama3.2', 'input_price_micros' => 100_000, 'output_price_micros' => 200_000, 'effective_from' => '2026-02-01']);
        $latest = AiPricing::factory()->create(['model' => 'llama3.2', 'input_price_micros' => 430_000, 'output_price_micros' => 1_540_000, 'effective_from' => '2026-03-01']);
        $request = AiRequest::factory()->create(['estimated_cost_micros' => 14, 'cost_status' => AiCostStatus::Computed, 'ai_pricing_id' => $latest->id]);

        $this->assertSame(0, Artisan::call('migrate:rollback', ['--path' => self::MIGRATIONS, '--step' => 1000, '--force' => true]));

        $this->assertFalse(Schema::hasColumn('ai_requests', 'estimated_cost_micros'));
        $this->assertFalse(Schema::hasColumn('ai_requests', 'cost_status'));
        $this->assertFalse(Schema::hasColumn('ai_requests', 'ai_pricing_id'));
        $this->assertTrue(Schema::hasColumn('ai_requests', 'estimated_cost'), 'Le retour arrière de la tâche 22.5 recrée l\'ancienne colonne.');
        $this->assertDatabaseHas('ai_requests', ['id' => $request->id]);
        $this->assertTrue(Schema::hasColumn('ai_pricing', 'input_price_per_million'));
        $this->assertFalse(Schema::hasColumn('ai_pricing', 'effective_from'));
        $this->assertSame(1, DB::table('ai_pricing')->where('model', 'llama3.2')->count(), 'Un seul prix par modèle dans l\'ancien format : le plus récent.');
        $this->assertSame('0.430000', (string) DB::table('ai_pricing')->where('model', 'llama3.2')->value('input_price_per_million'));

        $this->assertSame(0, Artisan::call('migrate', ['--force' => true]));

        $this->assertTrue(Schema::hasColumn('ai_requests', 'estimated_cost_micros'));
        $this->assertTrue(Schema::hasColumn('ai_pricing', 'effective_from'));
        $this->assertDatabaseHas('ai_requests', ['id' => $request->id]);
    }

    public function test_the_old_decimal_column_is_gone_and_the_previous_release_can_still_record_a_request(): void
    {
        $this->assertFalse(Schema::hasColumn('ai_requests', 'estimated_cost'));

        // Retour arrière du déploiement vers la tâche 22.4 : elle n'écrit plus `estimated_cost` (tâche 22.5).
        DB::table('ai_requests')->insert(['model' => 'llama3.2', 'estimated_cost_micros' => null, 'cost_status' => null, 'currency' => 'EUR', 'created_at' => now(), 'updated_at' => now()]);

        $this->assertSame(1, DB::table('ai_requests')->count());
    }

    public function test_the_initial_grid_comes_with_the_migration(): void
    {
        $this->assertSame(0, Artisan::call('migrate:rollback', ['--path' => self::MIGRATIONS, '--step' => 1000, '--force' => true]));
        $this->assertSame(0, Artisan::call('migrate', ['--force' => true]));

        $rows = DB::table('ai_pricing')->orderBy('model')->get();

        $this->assertSame(['llama3.2', 'qwen2.5:1.5b'], $rows->pluck('model')->all());
        $llama = $rows->firstWhere('model', 'llama3.2');
        $this->assertSame([430_000, 1_540_000], [(int) $llama->input_price_micros, (int) $llama->output_price_micros]);
        $qwen = $rows->firstWhere('model', 'qwen2.5:1.5b');
        $this->assertSame([215_000, 770_000], [(int) $qwen->input_price_micros, (int) $qwen->output_price_micros]);
        $this->assertSame(['EUR', 'EUR'], $rows->pluck('currency')->all());
        $this->assertSame(['2026-01-01 00:00:00', '2026-01-01 00:00:00'], $rows->pluck('effective_from')->all());
    }

    public function test_a_request_recorded_before_the_grid_existed_still_finds_the_initial_price(): void
    {
        $this->assertSame(0, Artisan::call('migrate:rollback', ['--path' => self::MIGRATIONS, '--step' => 1000, '--force' => true]));
        $this->assertSame(0, Artisan::call('migrate', ['--force' => true]));

        $price = app(AiPriceList::class)->priceFor('llama3.2:latest', Carbon::parse('2026-12-21 08:00:00', 'UTC'));

        $this->assertNotNull($price);
        $this->assertSame(430_000, $price->input_price_micros);
    }
}
