<?php

namespace Tests\Feature\Admin;

use App\Enums\AiCostStatus;
use App\Enums\AnswerOutcome;
use App\Models\AiRequest;
use App\Models\User;
use App\Services\AiCostFilters;
use App\Services\AiCostReport;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Totaux et regroupements de la page « Coûts IA » (tâche 22.3). Chaque calcul se fait en SQL
 * (une requête par regroupement) ; les jours sont ceux du fuseau d'affichage (Europe/Paris).
 */
class AiCostReportTest extends TestCase
{
    use RefreshDatabase;

    private AiCostReport $report;

    protected function setUp(): void
    {
        parent::setUp();

        $this->report = new AiCostReport;
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function request(string $at, array $attributes = []): AiRequest
    {
        return AiRequest::factory()->create([
            'created_at' => CarbonImmutable::parse($at, 'UTC'),
            'model' => 'llama3.2',
            'input_tokens' => 100,
            'output_tokens' => 10,
            'estimated_cost_micros' => 1_000,
            'cost_status' => AiCostStatus::Computed,
            'status' => AnswerOutcome::Answered,
            ...$attributes,
        ]);
    }

    private function filters(string $from = '2026-12-01', string $to = '2026-12-31'): AiCostFilters
    {
        return new AiCostFilters(
            from: CarbonImmutable::parse($from, config('app.display_timezone'))->utc(),
            to: CarbonImmutable::parse($to, config('app.display_timezone'))->addDay()->utc(),
        );
    }

    public function test_the_totals_add_up_requests_tokens_and_known_costs(): void
    {
        $this->request('2026-12-10 10:00:00');
        $this->request('2026-12-11 10:00:00', ['input_tokens' => 200, 'output_tokens' => 20, 'estimated_cost_micros' => 2_500]);

        $totals = $this->report->totals($this->filters());

        $this->assertSame(2, $totals->requests);
        $this->assertSame(300, $totals->inputTokens);
        $this->assertSame(30, $totals->outputTokens);
        $this->assertSame(3_500, $totals->costMicros);
        $this->assertSame(0, $totals->withoutCost);
        $this->assertSame(0, $totals->estimatedCost);
    }

    public function test_a_request_without_a_cost_is_counted_but_never_added_as_zero(): void
    {
        $this->request('2026-12-10 10:00:00');
        $this->request('2026-12-10 11:00:00', ['estimated_cost_micros' => null, 'cost_status' => AiCostStatus::NoPrice]);
        $this->request('2026-12-10 12:00:00', ['estimated_cost_micros' => null, 'cost_status' => AiCostStatus::NoTokens, 'input_tokens' => null, 'output_tokens' => null]);
        $this->request('2026-12-10 13:00:00', ['estimated_cost_micros' => null, 'cost_status' => null]);
        $this->request('2026-12-10 14:00:00', ['cost_status' => AiCostStatus::Estimated, 'estimated_cost_micros' => 400, 'input_tokens' => null, 'output_tokens' => null]);

        $totals = $this->report->totals($this->filters());

        $this->assertSame(5, $totals->requests);
        $this->assertSame(1_400, $totals->costMicros);
        $this->assertSame(3, $totals->withoutCost);
        $this->assertSame(1, $totals->estimatedCost);
        $this->assertSame(300, $totals->inputTokens);
    }

    public function test_the_totals_of_an_empty_period_are_zero(): void
    {
        $totals = $this->report->totals($this->filters());

        $this->assertSame(0, $totals->requests);
        $this->assertSame(0, $totals->costMicros);
        $this->assertSame(0, $totals->inputTokens);
    }

    public function test_the_period_includes_its_first_and_last_local_day_across_the_daylight_saving_change(): void
    {
        // Le 25/10/2026 dure 25 h à Paris : de 22:00 UTC la veille à 23:00 UTC.
        $this->request('2026-10-24 21:59:59');
        $this->request('2026-10-24 22:00:00');
        $this->request('2026-10-25 22:59:59');
        $this->request('2026-10-25 23:00:00');

        $totals = $this->report->totals($this->filters('2026-10-25', '2026-10-25'));

        $this->assertSame(2, $totals->requests);
    }

    public function test_filters_narrow_the_totals(): void
    {
        $alice = User::factory()->create(['email' => 'alice@example.com']);
        $bob = User::factory()->create(['email' => 'bob@example.com']);
        $this->request('2026-12-10 10:00:00', ['user_id' => $alice->id]);
        $this->request('2026-12-10 10:00:00', ['user_id' => $bob->id, 'model' => 'qwen2.5:1.5b', 'status' => AnswerOutcome::Failed]);

        $base = $this->filters();

        $this->assertSame(1, $this->report->totals($base->withUserId($alice->id))->requests);
        $this->assertSame(1, $this->report->totals($base->withUserSearch('bob@'))->requests);
        $this->assertSame(1, $this->report->totals($base->withModel('qwen2.5:1.5b'))->requests);
        $this->assertSame(1, $this->report->totals($base->withStatus(AnswerOutcome::Failed))->requests);
        $this->assertSame(0, $this->report->totals($base->withUserId($alice->id)->withStatus(AnswerOutcome::Failed))->requests);
    }

    public function test_a_search_with_like_wildcards_matches_them_literally(): void
    {
        $user = User::factory()->create(['email' => 'alice@example.com']);
        $this->request('2026-12-10 10:00:00', ['user_id' => $user->id]);

        $this->assertSame(0, $this->report->totals($this->filters()->withUserSearch('%'))->requests);
        $this->assertSame(0, $this->report->totals($this->filters()->withUserSearch('a_ice'))->requests);
    }

    public function test_requests_are_grouped_by_local_day_from_hourly_buckets(): void
    {
        // 23:30 UTC le 10/12 = 00:30 le 11/12 à Paris (hiver, UTC+1).
        $this->request('2026-12-10 22:59:00');
        $this->request('2026-12-10 23:30:00');
        $this->request('2026-12-11 08:00:00', ['estimated_cost_micros' => 2_000]);

        $days = $this->report->byDay($this->filters('2026-12-10', '2026-12-11'));

        $this->assertSame(['2026-12-10', '2026-12-11'], array_keys($days));
        $this->assertSame(1, $days['2026-12-10']->requests);
        $this->assertSame(2, $days['2026-12-11']->requests);
        $this->assertSame(3_000, $days['2026-12-11']->costMicros);
    }

    /**
     * Fuseaux de session MariaDB : celui du serveur (`SYSTEM`, la valeur par défaut, UTC en CI), UTC, et deux
     * décalages extrêmes. Le regroupement ne doit jamais en dépendre.
     *
     * @return array<string, array{string}>
     */
    public static function sessionTimeZones(): array
    {
        return [
            'défaut du serveur' => ['SYSTEM'],
            'UTC' => ['+00:00'],
            'Paris en hiver' => ['+01:00'],
            'décalage extrême est' => ['+13:00'],
            'décalage extrême ouest' => ['-11:00'],
        ];
    }

    #[DataProvider('sessionTimeZones')]
    public function test_a_request_at_new_years_eve_23h30_utc_is_counted_on_january_first_in_paris(string $sessionTimeZone): void
    {
        $original = (string) DB::selectOne('SELECT @@session.time_zone AS zone')->zone;
        DB::statement('SET time_zone = ?', [$sessionTimeZone]);

        try {
            $this->request('2026-12-31 22:59:59', ['estimated_cost_micros' => 100]);
            $this->request('2026-12-31 23:30:00', ['estimated_cost_micros' => 5_000]);

            $days = $this->report->byDay($this->filters('2026-12-31', '2027-01-01'));

            $this->assertSame(['2026-12-31', '2027-01-01'], array_keys($days));
            $this->assertSame(1, $days['2026-12-31']->requests);
            $this->assertSame(100, $days['2026-12-31']->costMicros);
            $this->assertSame(1, $days['2027-01-01']->requests);
            $this->assertSame(5_000, $days['2027-01-01']->costMicros);
        } finally {
            DB::statement('SET time_zone = ?', [$original]);
        }
    }

    #[DataProvider('sessionTimeZones')]
    public function test_a_request_in_summer_is_counted_on_the_paris_day_two_hours_ahead_of_utc(string $sessionTimeZone): void
    {
        $original = (string) DB::selectOne('SELECT @@session.time_zone AS zone')->zone;
        DB::statement('SET time_zone = ?', [$sessionTimeZone]);

        try {
            // Été : Paris = UTC+2. 21:59 UTC = 23:59 le 15/07 ; 22:00 UTC = minuit le 16/07.
            $this->request('2026-07-15 21:59:59');
            $this->request('2026-07-15 22:00:00');
            $this->request('2026-07-15 22:30:00');

            $days = $this->report->byDay($this->filters('2026-07-15', '2026-07-16'));

            $this->assertSame(1, $days['2026-07-15']->requests);
            $this->assertSame(2, $days['2026-07-16']->requests);
            // La période suit aussi les jours de Paris : le 16/07 commence à 22:00 UTC la veille.
            $this->assertSame(2, $this->report->totals($this->filters('2026-07-16', '2026-07-16'))->requests);
        } finally {
            DB::statement('SET time_zone = ?', [$original]);
        }
    }

    public function test_the_days_without_a_request_are_listed_with_zero(): void
    {
        $this->request('2026-12-10 10:00:00');
        $this->request('2026-12-13 10:00:00');

        $days = $this->report->byDay($this->filters('2026-12-10', '2026-12-13'));

        $this->assertSame(['2026-12-10', '2026-12-11', '2026-12-12', '2026-12-13'], array_keys($days));
        $this->assertSame(0, $days['2026-12-11']->requests);
    }

    public function test_requests_are_grouped_by_model(): void
    {
        $this->request('2026-12-10 10:00:00');
        $this->request('2026-12-10 11:00:00', ['estimated_cost_micros' => 9_000]);
        $this->request('2026-12-10 12:00:00', ['model' => 'qwen2.5:1.5b', 'estimated_cost_micros' => 500]);

        $models = $this->report->byModel($this->filters());

        $this->assertSame(['llama3.2', 'qwen2.5:1.5b'], array_keys($models));
        $this->assertSame(2, $models['llama3.2']->requests);
        $this->assertSame(10_000, $models['llama3.2']->costMicros);
    }

    public function test_users_are_ranked_by_cost_with_the_rest_grouped_and_deleted_accounts_together(): void
    {
        foreach (range(1, 12) as $rank) {
            $user = User::factory()->create();
            $this->request('2026-12-10 10:00:00', ['user_id' => $user->id, 'estimated_cost_micros' => $rank * 1_000]);
        }
        $this->request('2026-12-10 10:00:00', ['user_id' => null, 'estimated_cost_micros' => 100]);
        $this->request('2026-12-10 10:00:00', ['user_id' => null, 'estimated_cost_micros' => 100]);

        $groups = $this->report->byUser($this->filters());

        $this->assertCount(10, $groups->top);
        $this->assertSame(12_000, $groups->top[0]->costMicros);
        $this->assertNotNull($groups->top[0]->user);
        $this->assertNotNull($groups->others);
        // 12 comptes + les comptes supprimés = 13 groupes : 3 groupes dans « Autres » (1 000 + 2 000 + 200).
        $this->assertSame(3, $groups->othersGroupCount);
        $this->assertSame(4, $groups->others->requests);
        $this->assertSame(3_200, $groups->others->costMicros);
    }

    public function test_the_deleted_accounts_form_one_group_without_a_user(): void
    {
        $this->request('2026-12-10 10:00:00', ['user_id' => null]);
        $this->request('2026-12-10 11:00:00', ['user_id' => null]);

        $groups = $this->report->byUser($this->filters());

        $this->assertCount(1, $groups->top);
        $this->assertNull($groups->top[0]->user);
        $this->assertSame(2, $groups->top[0]->requests);
        $this->assertNull($groups->others);
    }

    public function test_the_listing_only_reads_numbers_and_the_identity_of_the_account(): void
    {
        $this->request('2026-12-10 10:00:00');

        $row = $this->report->requests($this->filters())->items()[0];

        $this->assertEqualsCanonicalizing(
            ['id', 'user_id', 'model', 'input_tokens', 'output_tokens', 'estimated_cost_micros', 'cost_status', 'status', 'created_at', 'user'],
            array_keys($row->getAttributes() + ['user' => 1]),
        );
    }
}
