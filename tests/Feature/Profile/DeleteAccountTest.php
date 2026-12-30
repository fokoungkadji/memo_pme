<?php

namespace Tests\Feature\Profile;

use App\Enums\ActivityAction;
use App\Livewire\Profile\DeleteAccount;
use App\Models\ActivityLog;
use App\Models\Conversation;
use App\Models\Document;
use App\Models\DocumentChunk;
use App\Models\Message;
use App\Models\Purchase;
use App\Models\User;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Mockery;
use RuntimeException;
use Tests\TestCase;

class DeleteAccountTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'Mot-de-passe-solide42';

    private function userWithKnownPassword(): User
    {
        return User::factory()->create(['password' => self::PASSWORD]);
    }

    public function test_a_user_can_delete_their_account_with_their_password(): void
    {
        $user = $this->userWithKnownPassword();

        Livewire::actingAs($user)
            ->test(DeleteAccount::class)
            ->set('password', self::PASSWORD)
            ->call('delete')
            ->assertHasNoErrors()
            ->assertRedirect(route('home'))
            ->assertNotDispatched('profile-action-started');

        $this->assertDatabaseMissing('users', ['id' => $user->id]);
        $this->assertGuest();
    }

    public function test_a_confirmation_message_is_shown_after_the_deletion(): void
    {
        $user = $this->userWithKnownPassword();

        Livewire::actingAs($user)
            ->test(DeleteAccount::class)
            ->set('password', self::PASSWORD)
            ->call('delete');

        $this->assertSame('Votre compte et vos documents ont été supprimés définitivement.', session('status'));
        $this->get(route('home'))->assertSee('Votre compte et vos documents ont été supprimés définitivement.');
    }

    public function test_a_failed_attempt_tells_the_other_forms_to_clear_their_success_message(): void
    {
        Livewire::actingAs($this->userWithKnownPassword())
            ->test(DeleteAccount::class)
            ->set('password', 'Mauvais-mot-de-passe1')
            ->call('delete')
            ->assertDispatched('profile-action-started');

        Livewire::actingAs($this->userWithKnownPassword())
            ->test(DeleteAccount::class)
            ->call('delete')
            ->assertHasErrors(['password'])
            ->assertDispatched('profile-action-started');
    }

    public function test_deleting_the_account_is_logged_before_the_deletion_with_the_ip_and_no_personal_data(): void
    {
        $user = $this->userWithKnownPassword();

        Livewire::actingAs($user)
            ->test(DeleteAccount::class)
            ->set('password', self::PASSWORD)
            ->call('delete');

        $log = ActivityLog::query()->where('action', ActivityAction::AccountDeleted->value)->sole();

        $this->assertNull($log->user_id);
        $this->assertSame('127.0.0.1', $log->ip_address);
        $this->assertSame(['id', 'user_id', 'action', 'subject_type', 'subject_id', 'subject_label', 'channel', 'ip_address', 'created_at'], array_keys($log->getAttributes()));
        $this->assertStringNotContainsString($user->email, json_encode($log->getAttributes()));
    }

    public function test_the_deletion_log_line_is_rolled_back_when_the_last_admin_is_protected(): void
    {
        $admin = User::factory()->admin()->create(['password' => self::PASSWORD]);

        Livewire::actingAs($admin)
            ->test(DeleteAccount::class)
            ->set('password', self::PASSWORD)
            ->call('delete')
            ->assertHasErrors(['password']);

        $this->assertDatabaseMissing('activity_logs', ['action' => ActivityAction::AccountDeleted->value]);
    }

    public function test_a_wrong_password_writes_no_deletion_log_line(): void
    {
        Livewire::actingAs($this->userWithKnownPassword())
            ->test(DeleteAccount::class)
            ->set('password', 'Mauvais-mot-de-passe1')
            ->call('delete');

        $this->assertDatabaseMissing('activity_logs', ['action' => ActivityAction::AccountDeleted->value]);
    }

    public function test_a_wrong_password_deletes_nothing(): void
    {
        $user = $this->userWithKnownPassword();

        Livewire::actingAs($user)
            ->test(DeleteAccount::class)
            ->set('password', 'Mauvais-mot-de-passe1')
            ->call('delete')
            ->assertHasErrors(['password'])
            ->assertSee('Le mot de passe saisi est incorrect.')
            ->assertNoRedirect();

        $this->assertDatabaseHas('users', ['id' => $user->id]);
    }

    public function test_an_empty_password_is_rejected(): void
    {
        $user = $this->userWithKnownPassword();

        Livewire::actingAs($user)
            ->test(DeleteAccount::class)
            ->call('delete')
            ->assertHasErrors(['password' => 'required']);

        $this->assertDatabaseHas('users', ['id' => $user->id]);
    }

    public function test_the_users_data_is_deleted_with_the_account(): void
    {
        $user = $this->userWithKnownPassword();
        $document = Document::factory()->for($user)->create();
        $chunk = DocumentChunk::factory()->for($document)->create();
        $conversation = Conversation::factory()->for($user)->create();
        $message = Message::factory()->for($conversation)->create();
        $otherDocument = Document::factory()->create();

        Livewire::actingAs($user)
            ->test(DeleteAccount::class)
            ->set('password', self::PASSWORD)
            ->call('delete');

        $this->assertDatabaseMissing('documents', ['id' => $document->id]);
        $this->assertDatabaseMissing('document_chunks', ['id' => $chunk->id]);
        $this->assertDatabaseMissing('conversations', ['id' => $conversation->id]);
        $this->assertDatabaseMissing('messages', ['id' => $message->id]);
        $this->assertDatabaseHas('documents', ['id' => $otherDocument->id]);
    }

    public function test_purchases_and_activity_logs_are_kept_without_owner(): void
    {
        $user = $this->userWithKnownPassword();
        $purchase = Purchase::factory()->for($user)->create();
        $log = ActivityLog::factory()->for($user)->create();

        Livewire::actingAs($user)
            ->test(DeleteAccount::class)
            ->set('password', self::PASSWORD)
            ->call('delete');

        $this->assertNull($purchase->refresh()->user_id);
        $this->assertNull($log->refresh()->user_id);
    }

    public function test_no_activity_log_row_disappears_when_the_account_is_deleted(): void
    {
        $user = $this->userWithKnownPassword();
        $ownLogIds = ActivityLog::factory()->for($user)->count(3)->create()->modelKeys();
        $otherLog = ActivityLog::factory()->create();
        $rowsBefore = ActivityLog::query()->count();

        Livewire::actingAs($user)
            ->test(DeleteAccount::class)
            ->set('password', self::PASSWORD)
            ->call('delete');

        // Les lignes d'avant, plus celle de la suppression elle-même : aucune n'a été effacée.
        $this->assertGreaterThanOrEqual($rowsBefore + 1, ActivityLog::query()->count());

        foreach ($ownLogIds as $id) {
            $this->assertDatabaseHas('activity_logs', ['id' => $id, 'user_id' => null]);
        }

        $this->assertSame($otherLog->user_id, $otherLog->refresh()->user_id);
    }

    public function test_the_activity_log_foreign_key_sets_the_owner_to_null_instead_of_deleting_rows(): void
    {
        $foreignKey = collect(Schema::getForeignKeys('activity_logs'))
            ->first(fn (array $key): bool => $key['columns'] === ['user_id']);

        $this->assertNotNull($foreignKey);
        $this->assertSame('set null', strtolower($foreignKey['on_delete']));
    }

    public function test_the_stored_files_of_the_documents_are_deleted(): void
    {
        $disk = Storage::fake('documents');
        $user = $this->userWithKnownPassword();
        $disk->put('mien.pdf', 'contenu');
        $disk->put('autre.pdf', 'contenu');
        Document::factory()->for($user)->create(['file_path' => 'mien.pdf']);
        Document::factory()->create(['file_path' => 'autre.pdf']);

        Livewire::actingAs($user)
            ->test(DeleteAccount::class)
            ->set('password', self::PASSWORD)
            ->call('delete');

        $disk->assertMissing('mien.pdf');
        $disk->assertExists('autre.pdf');
    }

    public function test_the_last_admin_cannot_delete_their_account(): void
    {
        $admin = User::factory()->admin()->create(['password' => self::PASSWORD]);

        Livewire::actingAs($admin)
            ->test(DeleteAccount::class)
            ->set('password', self::PASSWORD)
            ->call('delete')
            ->assertHasErrors(['password'])
            ->assertSee('dernier compte administrateur')
            ->assertNoRedirect();

        $this->assertDatabaseHas('users', ['id' => $admin->id]);
    }

    public function test_an_admin_can_delete_their_account_when_another_admin_exists(): void
    {
        $admin = User::factory()->admin()->create(['password' => self::PASSWORD]);
        User::factory()->admin()->create();

        Livewire::actingAs($admin)
            ->test(DeleteAccount::class)
            ->set('password', self::PASSWORD)
            ->call('delete')
            ->assertHasNoErrors();

        $this->assertDatabaseMissing('users', ['id' => $admin->id]);
    }

    public function test_wrong_password_attempts_are_rate_limited(): void
    {
        $user = $this->userWithKnownPassword();
        $component = Livewire::actingAs($user)->test(DeleteAccount::class);

        for ($attempt = 0; $attempt < 5; $attempt++) {
            $component->set('password', 'Mauvais-mot-de-passe1')->call('delete');
        }

        $component->set('password', self::PASSWORD)
            ->call('delete')
            ->assertHasErrors(['password'])
            ->assertSee('Trop de tentatives');

        $this->assertDatabaseHas('users', ['id' => $user->id]);
    }

    public function test_the_session_is_kept_when_the_deletion_is_refused(): void
    {
        $admin = User::factory()->admin()->create(['password' => self::PASSWORD]);

        Livewire::actingAs($admin)
            ->test(DeleteAccount::class)
            ->set('password', self::PASSWORD)
            ->call('delete');

        $this->assertAuthenticatedAs($admin);
    }

    public function test_a_storage_failure_does_not_block_the_deletion(): void
    {
        $user = $this->userWithKnownPassword();
        Document::factory()->for($user)->create(['file_path' => 'mien.pdf']);
        $disk = Mockery::mock(FilesystemAdapter::class);
        $disk->shouldReceive('delete')->once()->with(['mien.pdf'])->andThrow(new RuntimeException('Stockage indisponible'));
        Storage::shouldReceive('disk')->with('documents')->andReturn($disk);

        Livewire::actingAs($user)
            ->test(DeleteAccount::class)
            ->set('password', self::PASSWORD)
            ->call('delete')
            ->assertHasNoErrors()
            ->assertRedirect(route('home'));

        $this->assertDatabaseMissing('users', ['id' => $user->id]);
        $this->assertGuest();
    }

    public function test_deleting_the_account_removes_its_password_reset_request_only(): void
    {
        $user = $this->userWithKnownPassword();
        $other = User::factory()->create();
        Password::createToken($user);
        Password::createToken($other);

        Livewire::actingAs($user)->test(DeleteAccount::class)
            ->set('password', self::PASSWORD)
            ->call('delete');

        $this->assertDatabaseMissing('password_reset_tokens', ['email' => $user->email]);
        $this->assertDatabaseHas('password_reset_tokens', ['email' => $other->email]);
    }
}
