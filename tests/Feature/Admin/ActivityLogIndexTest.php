<?php

namespace Tests\Feature\Admin;

use App\Enums\ActivityAction;
use App\Livewire\Admin\ActivityLogIndex;
use App\Models\ActivityLog;
use App\Models\Document;
use App\Models\User;
use App\Services\ActivityLogger;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Tests\TestCase;

class ActivityLogIndexTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->admin()->create(['email' => 'admin@example.com']);
    }

    public function test_every_action_has_a_french_label(): void
    {
        foreach (ActivityAction::cases() as $action) {
            $this->assertNotSame('admin.actions.'.$action->name, $action->label(), $action->value);
        }
    }

    public function test_it_lists_the_actions_with_their_user_ip_and_paris_time(): void
    {
        $alice = User::factory()->create(['email' => 'alice@example.com']);
        ActivityLog::factory()->for($alice)->create([
            'action' => ActivityAction::Login,
            'ip_address' => '203.0.113.7',
            // 22 h 30 UTC en hiver = 23 h 30 à Paris.
            'created_at' => Carbon::parse('2026-12-20 22:30:00', 'UTC'),
        ]);

        Livewire::actingAs($this->admin)
            ->test(ActivityLogIndex::class)
            ->assertSee('Connexion')
            ->assertSee('alice<wbr>@example<wbr>.com', false)
            ->assertSee('203.0.113.7')
            ->assertSee('20/12/2026 à 23:30:00');
    }

    public function test_an_action_made_through_the_api_is_marked_api(): void
    {
        $alice = User::factory()->create();
        ActivityLog::factory()->for($alice)->create(['action' => ActivityAction::DocumentUpload, 'channel' => 'api']);

        Livewire::actingAs($this->admin)
            ->test(ActivityLogIndex::class)
            ->assertSeeHtml('data-channel="api"');
    }

    public function test_an_action_made_on_the_site_is_not_marked_api(): void
    {
        $alice = User::factory()->create();
        ActivityLog::factory()->for($alice)->create(['action' => ActivityAction::DocumentUpload, 'channel' => 'web']);

        Livewire::actingAs($this->admin)
            ->test(ActivityLogIndex::class)
            ->assertDontSeeHtml('data-channel="api"');
    }

    public function test_it_shows_the_target_of_an_admin_action(): void
    {
        $account = User::factory()->create(['name' => 'Alice Martin']);
        $document = Document::factory()->create(['title' => 'Contrat de bail']);
        ActivityLog::factory()->for($this->admin)->create(['action' => ActivityAction::AdminUserDeactivated, 'subject_type' => 'user', 'subject_id' => $account->id]);
        ActivityLog::factory()->for($this->admin)->create(['action' => ActivityAction::AdminDocumentViewed, 'subject_type' => 'document', 'subject_id' => $document->id]);
        ActivityLog::factory()->for($this->admin)->create(['action' => ActivityAction::AdminUserDeleted, 'subject_type' => 'user', 'subject_id' => 987654]);

        Livewire::actingAs($this->admin)
            ->test(ActivityLogIndex::class)
            ->assertSee('Alice Martin')
            ->assertSee(route('admin.users.show', $account), false)
            ->assertSee('Contrat de bail')
            ->assertSee('Compte n° 987654 (supprimé)');
    }

    public function test_it_filters_by_action(): void
    {
        ActivityLog::factory()->create(['action' => ActivityAction::Login, 'ip_address' => '198.51.100.1']);
        ActivityLog::factory()->create(['action' => ActivityAction::LoginFailed, 'ip_address' => '198.51.100.2']);

        Livewire::actingAs($this->admin)
            ->test(ActivityLogIndex::class)
            ->set('action', 'login.failed')
            ->assertSee('198.51.100.2')
            ->assertDontSee('198.51.100.1');
    }

    public function test_it_filters_by_user_email(): void
    {
        $alice = User::factory()->create(['email' => 'alice@example.com']);
        ActivityLog::factory()->for($alice)->create(['ip_address' => '198.51.100.1']);
        ActivityLog::factory()->create(['ip_address' => '198.51.100.2']);

        Livewire::actingAs($this->admin)
            ->test(ActivityLogIndex::class)
            ->set('user', 'alice@')
            ->assertSee('198.51.100.1')
            ->assertDontSee('198.51.100.2');
    }

    public function test_it_filters_by_ip_prefix(): void
    {
        ActivityLog::factory()->create(['ip_address' => '198.51.100.1']);
        ActivityLog::factory()->create(['ip_address' => '203.0.113.9']);

        Livewire::actingAs($this->admin)
            ->test(ActivityLogIndex::class)
            ->set('ip', '203.0.')
            ->assertSee('203.0.113.9')
            ->assertDontSee('198.51.100.1');
    }

    public function test_an_invalid_ip_filter_is_ignored(): void
    {
        ActivityLog::factory()->create(['ip_address' => '198.51.100.1']);

        Livewire::actingAs($this->admin)
            ->test(ActivityLogIndex::class)
            ->set('ip', "1' OR '1'='1")
            ->assertSee('198.51.100.1');
    }

    public function test_the_period_is_read_in_paris_time(): void
    {
        // 20/12 à 23 h 30 à Paris (22 h 30 UTC) : dans la journée du 20 pour Paris.
        ActivityLog::factory()->create(['ip_address' => '198.51.100.1', 'created_at' => Carbon::parse('2026-12-20 22:30:00', 'UTC')]);
        // 21/12 à 00 h 30 à Paris (23 h 30 UTC le 20) : le lendemain pour Paris.
        ActivityLog::factory()->create(['ip_address' => '198.51.100.2', 'created_at' => Carbon::parse('2026-12-20 23:30:00', 'UTC')]);

        Livewire::actingAs($this->admin)
            ->test(ActivityLogIndex::class)
            ->set('from', '2026-12-20')
            ->set('to', '2026-12-20')
            ->assertSee('198.51.100.1')
            ->assertDontSee('198.51.100.2')
            ->set('from', '2026-12-21')
            ->set('to', '')
            ->assertSee('198.51.100.2')
            ->assertDontSee('198.51.100.1');
    }

    public function test_invalid_dates_and_actions_are_ignored(): void
    {
        ActivityLog::factory()->create(['ip_address' => '198.51.100.1']);

        Livewire::actingAs($this->admin)
            ->test(ActivityLogIndex::class)
            ->set('from', '2026-13-45')
            ->set('to', 'hier')
            ->set('action', 'drop.table')
            ->assertOk()
            ->assertSee('198.51.100.1');
    }

    public function test_the_newest_actions_come_first_and_the_list_is_paginated(): void
    {
        ActivityLog::factory()->count(ActivityLogIndex::PER_PAGE)->create(['ip_address' => '198.51.100.1', 'created_at' => now()->subDay()]);
        ActivityLog::factory()->create(['ip_address' => '203.0.113.9', 'created_at' => now()]);

        Livewire::actingAs($this->admin)
            ->test(ActivityLogIndex::class)
            ->assertSeeInOrder(['203.0.113.9', '198.51.100.1'])
            ->assertViewHas('logs', fn ($logs): bool => $logs->count() === ActivityLogIndex::PER_PAGE && $logs->total() === ActivityLogIndex::PER_PAGE + 1);
    }

    public function test_filters_are_read_from_the_url(): void
    {
        $alice = User::factory()->create(['email' => 'alice@example.com']);
        ActivityLog::factory()->for($alice)->create(['ip_address' => '198.51.100.1']);
        ActivityLog::factory()->create(['ip_address' => '198.51.100.2']);

        $this->actingAs($this->admin)
            ->get(route('admin.activity.index', ['utilisateur' => 'alice@example.com']))
            ->assertOk()
            ->assertSee('198.51.100.1')
            ->assertDontSee('198.51.100.2');
    }

    /**
     * Le lien « Tout le journal de ce compte » filtre par identifiant : un email contenu
     * dans un autre (a@b.fr dans la@b.fr) ne mélange pas les deux historiques.
     */
    public function test_the_account_filter_shows_only_that_account(): void
    {
        $account = User::factory()->create(['email' => 'a@b.fr']);
        $other = User::factory()->create(['email' => 'la@b.fr']);
        ActivityLog::factory()->for($account)->create(['ip_address' => '198.51.100.1']);
        ActivityLog::factory()->for($other)->create(['ip_address' => '198.51.100.2']);

        $this->actingAs($this->admin)
            ->get(route('admin.activity.index', ['compte' => $account->id]))
            ->assertOk()
            ->assertSee('198.51.100.1')
            ->assertDontSee('198.51.100.2')
            ->assertSee('Voir tous les comptes');
    }

    public function test_an_invalid_account_filter_is_ignored(): void
    {
        ActivityLog::factory()->create(['ip_address' => '198.51.100.1']);

        $this->actingAs($this->admin)
            ->get(route('admin.activity.index', ['compte' => '1 OR 1=1']))
            ->assertOk()
            ->assertSee('198.51.100.1');
    }

    /**
     * Les jours de changement d'heure durent 23 ou 25 heures à Paris : la fin de la
     * journée « au » se calcule dans ce fuseau, pas en ajoutant 24 heures en UTC.
     */
    public function test_the_end_date_follows_daylight_saving_changes(): void
    {
        // 29 mars 2026 (passage à l'heure d'été) : 23:30 à Paris = 21:30 UTC ; 00:30 le 30 = 22:30 UTC.
        ActivityLog::factory()->create(['ip_address' => '198.51.100.1', 'created_at' => Carbon::parse('2026-03-29 21:30:00', 'UTC')]);
        ActivityLog::factory()->create(['ip_address' => '198.51.100.2', 'created_at' => Carbon::parse('2026-03-29 22:30:00', 'UTC')]);
        // 25 octobre 2026 (retour à l'heure d'hiver) : 23:30 à Paris = 22:30 UTC.
        ActivityLog::factory()->create(['ip_address' => '198.51.100.3', 'created_at' => Carbon::parse('2026-10-25 22:30:00', 'UTC')]);

        $this->actingAs($this->admin)
            ->get(route('admin.activity.index', ['du' => '2026-03-29', 'au' => '2026-03-29']))
            ->assertSee('198.51.100.1')
            ->assertDontSee('198.51.100.2');

        $this->actingAs($this->admin)
            ->get(route('admin.activity.index', ['du' => '2026-10-25', 'au' => '2026-10-25']))
            ->assertSee('198.51.100.3');
    }

    /**
     * Livewire décode les paramètres d'URL en JSON : sans précaution, « 10.0 » devenait
     * le nombre 10 et le filtre trouvait aussi « 100.x » (lien partagé, page rechargée).
     */
    public function test_an_ip_prefix_that_looks_like_a_number_is_kept_as_typed_in_the_url(): void
    {
        ActivityLog::factory()->create(['ip_address' => '10.0.0.1']);
        ActivityLog::factory()->create(['ip_address' => '100.64.0.1']);

        $this->actingAs($this->admin)
            ->get(route('admin.activity.index', ['ip' => '10.0']))
            ->assertOk()
            ->assertSee('10.0.0.1')
            ->assertDontSee('100.64.0.1');
    }

    public function test_inverted_dates_are_explained_instead_of_an_unexplained_empty_list(): void
    {
        Livewire::withQueryParams(['du' => '2026-12-24', 'au' => '2026-12-22'])
            ->actingAs($this->admin)
            ->test(ActivityLogIndex::class)
            ->assertSee('La date de début (24/12/2026) est après la date de fin (22/12/2026)');
    }

    public function test_an_invalid_ip_filter_is_announced_as_ignored(): void
    {
        ActivityLog::factory()->create();

        Livewire::withQueryParams(['ip' => '<script>'])
            ->actingAs($this->admin)
            ->test(ActivityLogIndex::class)
            ->assertSee('Adresse IP non valide : ce filtre est ignoré.')
            ->assertDontSee('<script>', false);
    }

    public function test_an_invalid_date_filter_is_announced_as_ignored(): void
    {
        Livewire::withQueryParams(['du' => '2026-13-45'])
            ->actingAs($this->admin)
            ->test(ActivityLogIndex::class)
            ->assertSee('Date de début non valide : ce filtre est ignoré.');
    }

    public function test_valid_filters_raise_no_warning(): void
    {
        Livewire::withQueryParams(['du' => '2026-12-22', 'au' => '2026-12-24', 'ip' => '127.0.'])
            ->actingAs($this->admin)
            ->test(ActivityLogIndex::class)
            ->assertDontSee('ce filtre est ignoré')
            ->assertDontSee('est après la date de fin');
    }

    public function test_a_document_action_shows_the_title_it_had_then_and_says_when_it_is_gone(): void
    {
        $owner = User::factory()->create();
        $kept = Document::factory()->for($owner)->create(['title' => 'Nouveau titre']);
        $logger = app(ActivityLogger::class);
        $logger->record(ActivityAction::DocumentUpload, $owner, $kept);
        $kept->forceFill(['title' => 'Titre changé ensuite'])->save();
        $gone = Document::factory()->for($owner)->create(['title' => 'Ancien devis']);
        $logger->record(ActivityAction::DocumentDelete, $owner, $gone);
        $gone->delete();

        Livewire::actingAs($this->admin)
            ->test(ActivityLogIndex::class)
            ->assertSee('Nouveau titre')
            ->assertSee(route('admin.documents.show', $kept->id), false)
            ->assertSee('« Ancien devis » (supprimé)');
    }

    public function test_a_long_document_title_can_wrap_anywhere_instead_of_widening_the_table(): void
    {
        $owner = User::factory()->create();
        $kept = Document::factory()->for($owner)->create(['title' => str_repeat('Rapport_annuel_', 8)]);
        $gone = Document::factory()->for($owner)->create(['title' => str_repeat('Ancien_devis_', 8)]);
        $logger = app(ActivityLogger::class);
        $logger->record(ActivityAction::DocumentUpload, $owner, $kept);
        $logger->record(ActivityAction::DocumentDelete, $owner, $gone);
        $gone->delete();

        $html = Livewire::actingAs($this->admin)->test(ActivityLogIndex::class)->html();

        // Dans un tableau, break-words ne réduit pas la largeur minimale d'une cellule :
        // un titre sans espace étirait la colonne « Cible » et poussait l'adresse IP hors de l'écran.
        $this->assertMatchesRegularExpression('/<a [^>]*class="link link-tap wrap-anywhere"[^>]*>Rapport_annuel_/', $html);
        $this->assertMatchesRegularExpression('/<span class="wrap-anywhere text-muted">«\x{00A0}Ancien_devis_/u', $html);
    }
}
