<?php

namespace Tests\Feature\Admin;

use App\Models\Document;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Un utilisateur normal qui rejoue la requête Livewire d'une page d'administration
 * (snapshot récupéré par un administrateur : l'empreinte ne dépend pas de la session)
 * est refusé par un 403, sans effet et sans ligne dans les logs. Le test passe par une
 * vraie requête HTTP, comme le navigateur.
 */
class ForgedAdminRequestTest extends TestCase
{
    use RefreshDatabase;

    /** @var list<MessageLogged> */
    private array $loggedMessages = [];

    private User $admin;

    private User $intruder;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('documents');
        $this->admin = User::factory()->admin()->create();
        $this->intruder = User::factory()->create();

        Event::listen(MessageLogged::class, function (MessageLogged $message): void {
            $this->loggedMessages[] = $message;
        });
    }

    public function test_a_regular_user_cannot_deactivate_an_account(): void
    {
        $account = User::factory()->create();
        $snapshot = $this->snapshot(route('admin.users.show', $account), 'admin.show-user');

        $this->sendUpdate($this->intruder, $snapshot, calls: [['method' => 'deactivate', 'params' => []]])->assertForbidden();

        $this->assertTrue($account->fresh()?->is_active);
        $this->assertNothingLogged();
    }

    public function test_a_regular_user_cannot_reactivate_an_account(): void
    {
        $account = User::factory()->inactive()->create();
        $snapshot = $this->snapshot(route('admin.users.show', $account), 'admin.show-user');

        $this->sendUpdate($this->intruder, $snapshot, calls: [['method' => 'reactivate', 'params' => []]])->assertForbidden();

        $this->assertFalse($account->fresh()?->is_active);
    }

    public function test_a_regular_user_cannot_delete_an_account(): void
    {
        $account = User::factory()->create();
        $snapshot = $this->snapshot(route('admin.users.show', $account), 'admin.show-user');

        $this->sendUpdate($this->intruder, $snapshot, ['confirmationEmail' => $account->email], [['method' => 'deleteAccount', 'params' => []]])
            ->assertForbidden();

        $this->assertDatabaseHas('users', ['id' => $account->id]);
    }

    public function test_a_regular_user_cannot_delete_a_document(): void
    {
        $document = Document::factory()->create();
        $snapshot = $this->snapshot(route('admin.documents.show', $document), 'admin.show-document');

        $this->sendUpdate($this->intruder, $snapshot, calls: [['method' => 'delete', 'params' => []]])->assertForbidden();

        $this->assertDatabaseHas('documents', ['id' => $document->id]);
    }

    public function test_a_regular_user_cannot_read_the_lists_through_livewire(): void
    {
        foreach ([
            [route('admin.users.index'), 'admin.user-index', ['search' => 'a']],
            [route('admin.documents.index'), 'admin.document-index', ['search' => 'a']],
            [route('admin.activity.index'), 'admin.activity-log-index', ['ip' => '1']],
            [route('admin.index'), 'admin.dashboard', []],
        ] as [$url, $name, $updates]) {
            $snapshot = $this->snapshot($url, $name);

            $this->sendUpdate($this->intruder, $snapshot, $updates, [['method' => '$refresh', 'params' => []]])->assertForbidden();
        }

        $this->assertNothingLogged();
    }

    public function test_the_locked_account_identifier_cannot_be_changed(): void
    {
        $account = User::factory()->create();
        $snapshot = $this->snapshot(route('admin.users.show', $account), 'admin.show-user');

        $this->sendUpdate($this->admin, $snapshot, ['userId' => $this->admin->id], [['method' => 'deactivate', 'params' => []]])
            ->assertForbidden();

        $this->assertTrue($account->fresh()?->is_active);
        $this->assertTrue($this->admin->fresh()?->is_active);
    }

    public function test_the_untouched_request_of_the_admin_works(): void
    {
        $account = User::factory()->create();
        $snapshot = $this->snapshot(route('admin.users.show', $account), 'admin.show-user');

        $this->sendUpdate($this->admin, $snapshot, calls: [['method' => 'deactivate', 'params' => []]])->assertOk();

        $this->assertFalse($account->fresh()?->is_active);
    }

    private function assertNothingLogged(): void
    {
        $this->assertSame([], array_map(
            fn (MessageLogged $message): string => $message->level.' '.$message->message,
            $this->loggedMessages,
        ));
    }

    /**
     * Snapshot du composant tel que le navigateur de l'administrateur le reçoit.
     *
     * @return array<string, mixed>
     */
    private function snapshot(string $url, string $componentName): array
    {
        $html = $this->actingAs($this->admin)->get($url)->assertOk()->getContent();

        preg_match_all('/wire:snapshot="([^"]+)"/', (string) $html, $matches);

        foreach ($matches[1] as $encoded) {
            /** @var array<string, mixed> $snapshot */
            $snapshot = json_decode(html_entity_decode($encoded, ENT_QUOTES), true);

            if (($snapshot['memo']['name'] ?? null) === $componentName) {
                return $snapshot;
            }
        }

        $this->fail("Composant {$componentName} introuvable dans la page.");
    }

    /**
     * @param  array<string, mixed>  $snapshot
     * @param  array<string, mixed>  $updates
     * @param  list<array{method: string, params: list<mixed>}>  $calls
     */
    private function sendUpdate(User $user, array $snapshot, array $updates = [], array $calls = []): TestResponse
    {
        return $this->actingAs($user)->postJson(
            app('livewire')->getUpdateUri(),
            ['components' => [[
                'snapshot' => json_encode($snapshot),
                'updates' => $updates,
                'calls' => $calls,
            ]]],
            ['X-Livewire' => '1'],
        );
    }
}
