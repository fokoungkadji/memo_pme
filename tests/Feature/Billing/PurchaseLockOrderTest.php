<?php

namespace Tests\Feature\Billing;

use App\Models\User;
use App\Services\AccountDeletionService;
use App\Services\PurchaseService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/**
 * Ordre des verrous partout : le compte, puis ses achats et son abonnement. Un ordre différent
 * entre la suppression d'un compte, un paiement et un renouvellement provoque des interblocages.
 */
class PurchaseLockOrderTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_payment_locks_the_account_before_the_purchase(): void
    {
        Queue::fake();
        $user = User::factory()->create();
        $purchases = app(PurchaseService::class);
        $purchase = $purchases->start($user, 'pack-50');

        $queries = $this->recordQueries(fn () => $purchases->complete($purchase));

        $this->assertLessThan(
            $this->firstMatch($queries, '/from `purchases`.*for update$/'),
            $this->firstMatch($queries, '/from `users`.*for update$/'),
        );
    }

    public function test_an_account_deletion_locks_the_account_before_touching_its_purchases(): void
    {
        Queue::fake();
        $user = User::factory()->create();
        app(PurchaseService::class)->start($user, 'pack-50');

        $queries = $this->recordQueries(fn () => app(AccountDeletionService::class)->delete($user));

        $this->assertLessThan(
            $this->firstMatch($queries, '/^update `purchases`/'),
            $this->firstMatch($queries, '/from `users`.*for update$/'),
        );
    }

    /**
     * @return list<string>
     */
    private function recordQueries(callable $action): array
    {
        $queries = [];
        DB::listen(function ($query) use (&$queries): void {
            $queries[] = $query->sql;
        });
        $action();

        return $queries;
    }

    /**
     * @param  list<string>  $queries
     */
    private function firstMatch(array $queries, string $pattern): int
    {
        $matches = preg_grep($pattern, $queries);
        $this->assertNotEmpty($matches, $pattern);

        return (int) array_key_first($matches);
    }
}
