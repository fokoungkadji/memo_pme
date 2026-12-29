<?php

namespace Tests\Feature\Admin;

use App\Enums\ActivityAction;
use App\Enums\AiCostStatus;
use App\Enums\DocumentType;
use App\Livewire\Admin\Dashboard;
use App\Models\ActivityLog;
use App\Models\AiRequest;
use App\Models\Document;
use App\Models\User;
use App\Services\AdminStatistics;
use App\Support\MicroEuros;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_counts_active_deactivated_and_unverified_accounts(): void
    {
        User::factory()->admin()->create();
        User::factory()->count(2)->create();
        User::factory()->inactive()->create();
        User::factory()->unverified()->create();

        $users = app(AdminStatistics::class)->users();

        $this->assertSame(['total' => 5, 'active' => 4, 'inactive' => 1, 'unverified' => 1], $users);
    }

    public function test_it_counts_documents_by_format_and_the_disk_space_used(): void
    {
        Document::factory()->count(2)->create(['type' => DocumentType::Pdf, 'size_bytes' => 1_000]);
        Document::factory()->create(['type' => DocumentType::Txt, 'size_bytes' => 500]);
        Document::factory()->create(['type' => DocumentType::Txt, 'size_bytes' => null]);

        $documents = app(AdminStatistics::class)->documents();

        $this->assertSame(4, $documents['total']);
        $this->assertSame(['txt' => 2, 'pdf' => 2, 'docx' => 0], $documents['byType']);
        $this->assertSame(2_500, $documents['bytes']);
        $this->assertSame(1, $documents['withoutSize']);
    }

    public function test_it_counts_documents_whose_extraction_failed(): void
    {
        Document::factory()->failed()->count(2)->create();
        Document::factory()->create();

        $this->assertSame(2, app(AdminStatistics::class)->documents()['failed']);
    }

    public function test_it_counts_registrations_and_uploads_of_the_last_7_and_30_days(): void
    {
        $this->travelTo(now()->subDays(3), fn () => User::factory()->create());
        $this->travelTo(now()->subDays(20), fn () => User::factory()->create());
        $this->travelTo(now()->subDays(40), fn () => User::factory()->create());
        $this->travelTo(now()->subDays(1), fn () => Document::factory()->create());
        $this->travelTo(now()->subDays(10), fn () => Document::factory()->create());

        $activity = app(AdminStatistics::class)->recentActivity();

        // Les documents de la fabrique créent aussi leur propriétaire, au même moment.
        $this->assertSame(['last7Days' => 2, 'last30Days' => 4], $activity['registrations']);
        $this->assertSame(['last7Days' => 1, 'last30Days' => 2], $activity['uploads']);
    }

    public function test_it_counts_recent_failed_logins_and_lockouts(): void
    {
        ActivityLog::factory()->create(['action' => ActivityAction::LoginFailed, 'user_id' => null, 'created_at' => now()->subHours(2)]);
        ActivityLog::factory()->create(['action' => ActivityAction::LoginFailed, 'user_id' => null, 'created_at' => now()->subDays(3)]);
        ActivityLog::factory()->create(['action' => ActivityAction::LoginFailed, 'user_id' => null, 'created_at' => now()->subDays(9)]);
        ActivityLog::factory()->create(['action' => ActivityAction::LoginLocked, 'user_id' => null, 'created_at' => now()->subHours(5)]);
        ActivityLog::factory()->create(['action' => ActivityAction::Login, 'created_at' => now()]);

        $security = app(AdminStatistics::class)->security();

        $this->assertSame(['last24Hours' => 1, 'last7Days' => 2], $security['failedLogins']);
        $this->assertSame(['last24Hours' => 1, 'last7Days' => 1], $security['lockouts']);
    }

    public function test_the_page_shows_the_figures_and_the_coming_soon_sections(): void
    {
        $admin = User::factory()->admin()->create();
        Document::factory()->for($admin)->create(['type' => DocumentType::Docx, 'size_bytes' => 1_572_864]);
        Document::factory()->for($admin)->failed()->create();

        Livewire::actingAs($admin)
            ->test(Dashboard::class)
            ->assertSee('Utilisateurs')
            ->assertSee("1,5\u{00A0}Mo")
            ->assertSee('Requêtes IA et coûts')
            ->assertSee('Achats')
            ->assertDontSee('Disponible bientôt')
            ->assertSee(route('admin.ai-costs.index'), false)
            ->assertSee(route('admin.documents.index', ['statut' => 'failed']), false);
    }

    public function test_it_shows_the_ai_cost_of_the_last_30_days(): void
    {
        $this->travelTo('2026-12-29 10:00:00');
        AiRequest::factory()->create(['estimated_cost_micros' => 1_500_000]);
        AiRequest::factory()->create(['estimated_cost_micros' => null, 'cost_status' => AiCostStatus::NoPrice]);
        AiRequest::factory()->create(['estimated_cost_micros' => 9_000_000, 'created_at' => now()->subDays(40)]);

        Livewire::actingAs(User::factory()->admin()->create())
            ->test(Dashboard::class)
            ->assertSee(MicroEuros::format(1_500_000))
            ->assertDontSee(MicroEuros::format(10_500_000))
            ->assertSee('génération seulement')
            ->assertSee('1 requête sans coût');
    }

    public function test_an_unknown_ai_cost_is_never_shown_as_zero(): void
    {
        AiRequest::factory()->create(['estimated_cost_micros' => null, 'cost_status' => AiCostStatus::NoTokens]);

        Livewire::actingAs(User::factory()->admin()->create())
            ->test(Dashboard::class)
            ->assertSeeInOrder(['Coût IA (30 jours)', '—', 'dont 1 requête sans coût']);
    }
}
