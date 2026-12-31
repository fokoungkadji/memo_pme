<?php

namespace Tests\Feature\Demo;

use App\Models\Conversation;
use App\Models\CreditReservation;
use App\Models\Document;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ResetDemoAccountTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake((string) config('documents.disk'));
    }

    public function test_it_removes_the_documents_and_conversations_of_that_account_only(): void
    {
        $account = $this->demoAccount();
        $other = $this->demoAccount();

        $this->artisan('demo:reset-account', ['user' => $account->id, '--force' => true])->assertSuccessful();

        $this->assertSame(0, $account->documents()->count());
        $this->assertSame(0, $account->conversations()->count());
        $this->assertSame(1, $other->documents()->count());
        $this->assertSame(1, $other->conversations()->count());
        $this->assertModelExists($account);
    }

    public function test_it_asks_before_deleting_and_keeps_everything_when_refused(): void
    {
        $account = $this->demoAccount();

        $this->artisan('demo:reset-account', ['user' => $account->id])
            ->expectsOutputToContain($account->email)
            ->expectsConfirmation('Supprimer définitivement ces documents et conversations ?', 'no')
            ->assertFailed();

        $this->assertSame(1, $account->documents()->count());
    }

    public function test_a_dry_run_deletes_nothing(): void
    {
        $account = $this->demoAccount();

        $this->artisan('demo:reset-account', ['user' => $account->id, '--dry-run' => true])->assertSuccessful();

        $this->assertSame(1, $account->documents()->count());
        $this->assertSame(1, $account->conversations()->count());
    }

    public function test_it_refuses_an_account_whose_documents_are_not_the_demo_corpus(): void
    {
        $account = User::factory()->create();
        Document::factory()->for($account)->create(['original_name' => 'mon-contrat.pdf']);

        $this->artisan('demo:reset-account', ['user' => $account->id, '--force' => true])->assertFailed();

        $this->assertSame(1, $account->documents()->count());
    }

    public function test_it_refuses_an_account_that_only_has_conversations(): void
    {
        $account = User::factory()->create();
        Conversation::factory()->for($account)->create();

        $this->artisan('demo:reset-account', ['user' => $account->id, '--force' => true])->assertFailed();

        $this->assertSame(1, $account->conversations()->count());
    }

    public function test_other_documents_are_only_deleted_when_asked_explicitly(): void
    {
        $account = $this->demoAccount();
        Document::factory()->for($account)->create(['original_name' => 'mon-contrat.pdf']);

        $this->artisan('demo:reset-account', ['user' => $account->id, '--force' => true])->assertFailed();
        $this->assertSame(2, $account->documents()->count());
        $this->assertSame(1, $account->conversations()->count());

        $this->artisan('demo:reset-account', ['user' => $account->id, '--force' => true, '--with-other-documents' => true])
            ->assertSuccessful();
        $this->assertSame(0, $account->documents()->count());
    }

    public function test_it_refuses_an_administrator(): void
    {
        $admin = User::factory()->admin()->create();
        Conversation::factory()->for($admin)->create();

        $this->artisan('demo:reset-account', ['user' => $admin->id, '--force' => true])->assertFailed();

        $this->assertSame(1, $admin->conversations()->count());
    }

    public function test_nothing_is_deleted_while_an_answer_is_being_written(): void
    {
        $account = $this->demoAccount();
        CreditReservation::factory()->for($account)->create(['alive_until' => now()->addMinute()]);

        $this->artisan('demo:reset-account', ['user' => $account->id, '--force' => true])->assertFailed();

        $this->assertSame(1, $account->documents()->count());
        $this->assertSame(1, $account->conversations()->count());
    }

    private function demoAccount(): User
    {
        $account = User::factory()->create();
        Document::factory()->for($account)->create(['original_name' => '01-procedure-remboursement-frais.docx']);
        Conversation::factory()->for($account)->create();

        return $account;
    }
}
