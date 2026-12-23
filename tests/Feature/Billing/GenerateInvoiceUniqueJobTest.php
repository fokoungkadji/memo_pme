<?php

namespace Tests\Feature\Billing;

use App\Jobs\GenerateInvoice;
use App\Models\Purchase;
use App\Models\User;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class GenerateInvoiceUniqueJobTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_job_is_unique_per_purchase(): void
    {
        $first = Purchase::factory()->for(User::factory()->create())->create();
        $second = Purchase::factory()->for(User::factory()->create())->create();

        $this->assertInstanceOf(ShouldBeUnique::class, new GenerateInvoice($first));
        $this->assertSame((string) $first->id, (new GenerateInvoice($first))->uniqueId());
        $this->assertNotSame((new GenerateInvoice($first))->uniqueId(), (new GenerateInvoice($second))->uniqueId());
    }

    public function test_a_second_dispatch_for_the_same_purchase_is_not_queued_while_the_first_waits(): void
    {
        config(['queue.default' => 'database']);
        $purchase = Purchase::factory()->for(User::factory()->create())->create(['paid_at' => now()->subHour()]);

        dispatch(new GenerateInvoice($purchase));
        dispatch(new GenerateInvoice($purchase));
        dispatch(new GenerateInvoice(Purchase::factory()->for(User::factory()->create())->create()));

        $this->assertSame(2, DB::table('jobs')->count());
    }

    public function test_the_catch_up_command_does_not_pile_up_jobs_run_after_run(): void
    {
        config(['queue.default' => 'database']);
        Purchase::factory()->for(User::factory()->create())->create(['paid_at' => now()->subHour()]);

        $this->artisan('billing:generate-missing-invoices')->assertSuccessful();
        $this->artisan('billing:generate-missing-invoices')->assertSuccessful();
        $this->artisan('billing:generate-missing-invoices')->assertSuccessful();

        $this->assertSame(1, DB::table('jobs')->count());
    }
}
