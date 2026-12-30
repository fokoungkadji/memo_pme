<?php

namespace Tests\Feature\Admin;

use App\Enums\ActivityAction;
use App\Enums\SubscriptionStatus;
use App\Enums\UserRole;
use App\Livewire\Admin\ShowUser;
use App\Models\ActivityLog;
use App\Models\Document;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class ShowUserTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->admin()->create();
    }

    public function test_it_shows_the_account_its_documents_credits_and_recent_actions(): void
    {
        $account = User::factory()->create(['name' => 'Alice Martin', 'email' => 'alice@example.com']);
        $account->forceFill(['credits_balance' => 42, 'free_requests_left' => 7])->save();
        Document::factory()->count(2)->for($account)->create();
        ActivityLog::factory()->for($account)->create(['action' => ActivityAction::DocumentUpload]);

        Livewire::actingAs($this->admin)
            ->test(ShowUser::class, ['user' => $account->id])
            ->assertSee('Alice Martin')
            ->assertSee('alice<wbr>@example<wbr>.com', false)
            ->assertSee('42')
            ->assertSee('7')
            ->assertSee('Dépôt d’un document')
            ->assertSee(route('admin.documents.index', ['proprietaire' => $account->id]), false)
            ->assertViewHas('account', fn (User $shown): bool => $shown->documents_count === 2);
    }

    public function test_only_the_20_latest_actions_are_shown(): void
    {
        $account = User::factory()->create();
        ActivityLog::factory()->count(25)->for($account)->create(['action' => ActivityAction::Login]);

        Livewire::actingAs($this->admin)
            ->test(ShowUser::class, ['user' => $account->id])
            ->assertViewHas('recentLogs', fn ($logs): bool => $logs->count() === ShowUser::RECENT_LOGS);
    }

    public function test_an_admin_deactivates_and_reactivates_an_account(): void
    {
        $account = User::factory()->create();

        $component = Livewire::actingAs($this->admin)
            ->test(ShowUser::class, ['user' => $account->id])
            ->call('deactivate')
            ->assertHasNoErrors()
            ->assertSet('notice', __('admin.user_deactivated'));

        $this->assertFalse($account->fresh()?->is_active);

        $component->call('reactivate')->assertHasNoErrors();

        $this->assertTrue($account->fresh()?->is_active);
        $this->assertSame(1, ActivityLog::query()->where('action', ActivityAction::AdminUserDeactivated)->count());
        $this->assertSame(1, ActivityLog::query()->where('action', ActivityAction::AdminUserReactivated)->count());
    }

    public function test_a_deactivated_account_is_logged_out_at_its_next_request(): void
    {
        $account = User::factory()->create();

        Livewire::actingAs($this->admin)->test(ShowUser::class, ['user' => $account->id])->call('deactivate');

        $this->actingAs($account->fresh() ?? $account)
            ->get(route('documents.index'))
            ->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_an_admin_cannot_deactivate_or_delete_their_own_account(): void
    {
        User::factory()->admin()->create();

        Livewire::actingAs($this->admin)
            ->test(ShowUser::class, ['user' => $this->admin->id])
            ->assertDontSee('Désactiver ce compte')
            ->assertDontSee('Supprimer ce compte')
            ->call('deactivate')
            ->assertForbidden();

        Livewire::actingAs($this->admin)
            ->test(ShowUser::class, ['user' => $this->admin->id])
            ->set('confirmationEmail', $this->admin->email)
            ->call('deleteAccount')
            ->assertForbidden();

        $this->assertTrue($this->admin->fresh()?->is_active);
    }

    public function test_an_admin_deletes_an_account_after_typing_its_email(): void
    {
        $disk = Storage::fake('documents');
        $account = User::factory()->create(['email' => 'alice@example.com']);
        $disk->put('fichier.pdf', 'contenu');
        Document::factory()->for($account)->create(['file_path' => 'fichier.pdf']);
        $oldLog = ActivityLog::factory()->for($account)->create(['action' => ActivityAction::Login]);

        Livewire::actingAs($this->admin)
            ->test(ShowUser::class, ['user' => $account->id])
            ->set('confirmationEmail', '  ALICE@example.com ')
            ->call('deleteAccount')
            ->assertHasNoErrors()
            ->assertRedirect(route('admin.users.index'));

        $this->assertDatabaseMissing('users', ['id' => $account->id]);
        $disk->assertMissing('fichier.pdf');
        $this->assertDatabaseHas('activity_logs', ['id' => $oldLog->id, 'user_id' => null]);
        $this->assertDatabaseHas('activity_logs', [
            'user_id' => $this->admin->id,
            'action' => ActivityAction::AdminUserDeleted->value,
            'subject_id' => $account->id,
        ]);
        $this->assertSame('Le compte « '.$account->name.' » et ses documents ont été supprimés.', session('status'));
    }

    public function test_a_wrong_email_does_not_delete_the_account(): void
    {
        $account = User::factory()->create(['email' => 'alice@example.com']);

        Livewire::actingAs($this->admin)
            ->test(ShowUser::class, ['user' => $account->id])
            ->set('confirmationEmail', 'bruno@example.com')
            ->call('deleteAccount')
            ->assertHasErrors(['confirmationEmail']);

        Livewire::actingAs($this->admin)
            ->test(ShowUser::class, ['user' => $account->id])
            ->call('deleteAccount')
            ->assertHasErrors(['confirmationEmail']);

        $this->assertDatabaseHas('users', ['id' => $account->id]);
        $this->assertSame(0, ActivityLog::query()->where('action', ActivityAction::AdminUserDeleted)->count());
    }

    public function test_an_admin_can_delete_another_admin(): void
    {
        $otherAdmin = User::factory()->admin()->create();

        Livewire::actingAs($this->admin)
            ->test(ShowUser::class, ['user' => $otherAdmin->id])
            ->set('confirmationEmail', $otherAdmin->email)
            ->call('deleteAccount')
            ->assertRedirect(route('admin.users.index'));

        $this->assertDatabaseMissing('users', ['id' => $otherAdmin->id]);
    }

    public function test_admin_actions_are_rate_limited(): void
    {
        $account = User::factory()->create();
        $component = Livewire::actingAs($this->admin)->test(ShowUser::class, ['user' => $account->id]);

        for ($attempt = 0; $attempt < ShowUser::ACTIONS_PER_MINUTE; $attempt++) {
            $component->call($attempt % 2 === 0 ? 'deactivate' : 'reactivate');
        }

        $component->call('deactivate')->assertHasErrors(['action']);
        $this->assertTrue($account->fresh()?->is_active);
    }

    /**
     * La suppression se confirme dans une fenêtre : le refus doit s'y afficher (sous le
     * champ de l'email), pas sur la page cachée derrière.
     */
    public function test_a_rate_limited_deletion_shows_its_error_in_the_confirmation_dialog(): void
    {
        $account = User::factory()->create(['email' => 'alice@example.com']);
        $component = Livewire::actingAs($this->admin)->test(ShowUser::class, ['user' => $account->id]);

        for ($attempt = 0; $attempt < ShowUser::ACTIONS_PER_MINUTE; $attempt++) {
            $component->call($attempt % 2 === 0 ? 'deactivate' : 'reactivate');
        }

        $component->set('confirmationEmail', 'alice@example.com')
            ->call('deleteAccount')
            ->assertHasErrors(['confirmationEmail']);
        $this->assertDatabaseHas('users', ['id' => $account->id]);
    }

    public function test_the_full_journal_link_filters_on_this_account_only(): void
    {
        $account = User::factory()->create(['email' => 'a@b.fr']);

        Livewire::actingAs($this->admin)
            ->test(ShowUser::class, ['user' => $account->id])
            ->assertSee(route('admin.activity.index', ['compte' => $account->id]), false);
    }

    public function test_an_action_on_an_account_deleted_meanwhile_gives_a_404(): void
    {
        $account = User::factory()->create();
        $component = Livewire::actingAs($this->admin)->test(ShowUser::class, ['user' => $account->id]);

        $account->delete();

        $component->call('deactivate')->assertNotFound();
    }

    public function test_an_admin_who_lost_the_admin_role_can_no_longer_act(): void
    {
        $account = User::factory()->create();
        User::factory()->admin()->create();
        $component = Livewire::actingAs($this->admin)->test(ShowUser::class, ['user' => $account->id]);

        $this->admin->forceFill(['role' => UserRole::User])->save();

        $component->call('deactivate')->assertForbidden();
        $this->assertTrue($account->fresh()?->is_active);
    }

    public function test_an_empty_confirmation_says_the_email_is_required(): void
    {
        $account = User::factory()->create();

        Livewire::actingAs($this->admin)
            ->test(ShowUser::class, ['user' => $account->id])
            ->set('confirmationEmail', '   ')
            ->call('deleteAccount')
            ->assertHasErrors(['confirmationEmail'])
            ->assertSee('Le champ adresse email du compte est obligatoire.')
            ->assertDispatched('admin-delete-refused');

        $this->assertModelExists($account);
    }

    public function test_a_wrong_confirmation_asks_the_window_to_focus_the_field_again(): void
    {
        $account = User::factory()->create(['email' => 'alice@example.com']);

        Livewire::actingAs($this->admin)
            ->test(ShowUser::class, ['user' => $account->id])
            ->set('confirmationEmail', 'autre@example.com')
            ->call('deleteAccount')
            ->assertSee('L’adresse saisie ne correspond pas à celle du compte.')
            ->assertDispatched('admin-delete-refused');
    }

    public function test_the_deletion_message_names_the_deleted_account(): void
    {
        $account = User::factory()->create(['name' => 'Alice <b>Martin</b>', 'email' => 'alice@example.com']);

        Livewire::actingAs($this->admin)
            ->test(ShowUser::class, ['user' => $account->id])
            ->set('confirmationEmail', 'alice@example.com')
            ->call('deleteAccount')
            ->assertRedirect(route('admin.users.index'));

        $this->assertSame('Le compte « Alice <b>Martin</b> » et ses documents ont été supprimés.', session('status'));
    }

    public function test_the_email_can_only_break_before_its_dots_and_its_at_sign(): void
    {
        $account = User::factory()->create(['email' => 'recette.admin@example.com']);

        Livewire::actingAs($this->admin)
            ->test(ShowUser::class, ['user' => $account->id])
            ->assertSee('recette<wbr>.admin<wbr>@example<wbr>.com', false)
            ->assertDontSee('break-all', false);
    }

    public function test_the_page_shows_a_running_subscription(): void
    {
        $account = User::factory()->create();
        Subscription::factory()->for($account)->create([
            'requests_left' => 120,
            'requests_per_period' => 300,
            'current_period_ends_at' => '2027-01-23 10:00:00',
        ]);

        Livewire::actingAs($this->admin)
            ->test(ShowUser::class, ['user' => $account->id])
            ->assertSeeInOrder(['Abonnement', 'Actif', 'prochain renouvellement le 23/01/2027', '120 requêtes restantes sur 300']);
    }

    public function test_the_page_shows_a_cancelled_subscription_still_usable(): void
    {
        $account = User::factory()->create();
        Subscription::factory()->for($account)->create([
            'status' => SubscriptionStatus::Cancelled,
            'current_period_ends_at' => now()->addDays(5),
        ]);

        Livewire::actingAs($this->admin)
            ->test(ShowUser::class, ['user' => $account->id])
            ->assertSee('Résilié, utilisable jusqu’au '.now()->addDays(5)->timezone(config('app.display_timezone'))->subDay()->format('d/m/Y').' inclus');
    }

    public function test_the_page_says_when_there_is_no_subscription(): void
    {
        Livewire::actingAs($this->admin)
            ->test(ShowUser::class, ['user' => User::factory()->create()->id])
            ->assertSeeInOrder(['Abonnement', 'Aucun']);
    }

    public function test_an_admin_on_their_own_page_is_told_why_there_is_no_action(): void
    {
        Livewire::actingAs($this->admin)
            ->test(ShowUser::class, ['user' => $this->admin->id])
            ->assertSee('C’est votre propre compte')
            ->assertSee('pour ne pas vous bloquer vous-même')
            ->assertSee(route('profile'), false)
            ->assertDontSee('Supprimer ce compte');
    }

    public function test_the_status_notice_takes_the_focus_after_a_reactivation(): void
    {
        $account = User::factory()->inactive()->create();

        Livewire::actingAs($this->admin)
            ->test(ShowUser::class, ['user' => $account->id])
            ->call('reactivate')
            ->assertSee('x-data="focusOnShow"', false);
    }

    public function test_each_new_status_notice_is_a_new_element_so_it_takes_the_focus_again(): void
    {
        $account = User::factory()->create();

        // Livewire garde un élément dont la clé ne change pas : Alpine ne relancerait pas
        // init(), et le focus tomberait sur <body> à la deuxième action.
        Livewire::actingAs($this->admin)
            ->test(ShowUser::class, ['user' => $account->id])
            ->call('deactivate')
            ->assertSee('wire:key="status-notice-1"', false)
            ->call('reactivate')
            ->assertSee('wire:key="status-notice-2"', false)
            ->call('deactivate')
            ->assertSee('wire:key="status-notice-3"', false);
    }

    public function test_the_back_link_is_44_pixels_high_on_small_screens(): void
    {
        Livewire::actingAs($this->admin)
            ->test(ShowUser::class, ['user' => User::factory()->create()->id])
            ->assertSee('min-h-11 items-center gap-1.5 rounded-md text-sm lg:min-h-0', false);
    }
}
