<?php

namespace Tests\Feature\Admin;

use App\Enums\ActivityAction;
use App\Enums\AiCostStatus;
use App\Enums\AnswerOutcome;
use App\Http\Controllers\AdminExportAiCostsController;
use App\Models\ActivityLog;
use App\Models\AiRequest;
use App\Models\User;
use App\Services\AiCostExporter;
use App\Services\AiCostFilterReader;
use App\Services\AiCostReport;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Tests\TestCase;

/**
 * Export CSV de la page « Coûts IA » (tâche 22.4). Le temps est figé au 29/12/2026 12:00 UTC (13:00 à
 * Paris) : la période par défaut est donc du 30/11/2026 au 29/12/2026.
 */
class AiCostExportTest extends TestCase
{
    use RefreshDatabase;

    private const string BOM = "\xEF\xBB\xBF";

    private const array HEADER = [
        'Date (heure de Paris)',
        'Identifiant du compte',
        'Email',
        'Modèle',
        'Statut',
        'Tokens en entrée',
        'Tokens en sortie',
        'Coût estimé, génération seulement (€)',
        'État du coût',
    ];

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(CarbonImmutable::parse('2026-12-29 12:00:00', 'UTC'));
        $this->admin = User::factory()->admin()->create();
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function request(string $at = '2026-12-20 10:00:00', array $attributes = []): AiRequest
    {
        return AiRequest::factory()->create([
            'created_at' => CarbonImmutable::parse($at, 'UTC'),
            'model' => 'llama3.2',
            'input_tokens' => 1_200,
            'output_tokens' => 80,
            'estimated_cost_micros' => 640,
            'cost_status' => AiCostStatus::Computed,
            'status' => AnswerOutcome::Answered,
            ...$attributes,
        ]);
    }

    /**
     * @param  array<string, string>  $query
     */
    private function export(array $query = [], ?User $as = null): string
    {
        $response = $this->actingAs($as ?? $this->admin)->get(route('admin.ai-costs.export', $query));
        $response->assertOk();

        return $response->streamedContent();
    }

    /**
     * Relit le fichier comme un tableur (séparateur « ; », guillemets), sans la marque d'ordre des octets.
     *
     * @return list<list<string|null>>
     */
    private function parse(string $content): array
    {
        $this->assertStringStartsWith(self::BOM, $content);

        $handle = fopen('php://memory', 'r+');
        fwrite($handle, substr($content, strlen(self::BOM)));
        rewind($handle);

        $rows = [];
        while (($row = fgetcsv($handle, 0, ';', '"', '')) !== false) {
            $rows[] = $row;
        }

        fclose($handle);

        return $rows;
    }

    // --- Contenu ---

    public function test_the_file_starts_with_a_byte_order_mark_then_the_header_and_uses_crlf(): void
    {
        $this->request();

        $content = $this->export();

        $this->assertStringStartsWith(self::BOM, $content);
        $this->assertStringStartsWith(self::BOM.implode(';', self::HEADER)."\r\n", $content);
        $this->assertStringEndsWith("\r\n", $content);
        $this->assertSame(2, substr_count($content, "\r\n"));
    }

    public function test_the_cost_column_says_the_generation_only_so_the_file_never_passes_for_an_invoice(): void
    {
        $this->request();

        $header = $this->parse($this->export())[0];

        $this->assertSame('Coût estimé, génération seulement (€)', $header[7]);
        $this->assertStringContainsString('génération seulement', implode(';', $header));
    }

    public function test_an_unknown_model_is_ignored_like_on_the_page_and_the_file_keeps_every_request(): void
    {
        $this->request();
        $this->request(attributes: ['model' => 'qwen-recette']);

        $this->assertCount(3, $this->parse($this->export(['modele' => 'modele-jamais-vu'])));
        $this->assertCount(2, $this->parse($this->export(['modele' => 'qwen-recette'])));
    }

    public function test_the_response_is_a_csv_download_that_must_not_be_cached(): void
    {
        $this->request();

        $response = $this->actingAs($this->admin)->get(route('admin.ai-costs.export'));

        $response->assertOk()->assertDownload('couts-ia_2026-11-30_2026-12-29.csv');
        $this->assertStringStartsWith('text/csv', (string) $response->headers->get('Content-Type'));
        $this->assertStringContainsString('charset=UTF-8', (string) $response->headers->get('Content-Type'));
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        $response->streamedContent();
    }

    public function test_a_row_has_the_date_in_paris_time_the_account_id_email_model_status_tokens_and_cost(): void
    {
        $user = User::factory()->create(['email' => 'alice@example.com']);
        $this->request('2026-12-20 10:00:00', ['user_id' => $user->id]);

        $rows = $this->parse($this->export());

        $this->assertSame(self::HEADER, $rows[0]);
        $this->assertSame(
            ['2026-12-20 11:00:00', (string) $user->id, 'alice@example.com', 'llama3.2', 'Répondue', '1200', '80', '0,000640', 'Calculé'],
            $rows[1],
        );
    }

    public function test_the_cost_is_written_in_euros_with_a_decimal_comma_and_no_thousands_separator(): void
    {
        $this->request('2026-12-20 10:00:00', ['estimated_cost_micros' => 1_234_567_890]);
        $this->request('2026-12-21 10:00:00', ['estimated_cost_micros' => 430_000]);
        $this->request('2026-12-22 10:00:00', ['estimated_cost_micros' => 0]);

        $costs = array_column(array_slice($this->parse($this->export()), 1), 7);

        $this->assertSame(['1234,567890', '0,430000', '0,000000'], $costs);
    }

    public function test_a_missing_cost_or_token_count_is_an_empty_cell_never_a_zero(): void
    {
        $this->request('2026-12-20 10:00:00', [
            'input_tokens' => null,
            'output_tokens' => null,
            'estimated_cost_micros' => null,
            'cost_status' => AiCostStatus::NoTokens,
            'status' => AnswerOutcome::StoppedBeforeText,
        ]);
        $this->request('2026-12-21 10:00:00', ['estimated_cost_micros' => null, 'cost_status' => null, 'status' => null]);

        $rows = array_slice($this->parse($this->export()), 1);

        $this->assertSame(['', '', '', 'Sans tokens'], [$rows[0][5], $rows[0][6], $rows[0][7], $rows[0][8]]);
        $this->assertSame('Arrêtée avant le premier mot', $rows[0][4]);
        $this->assertSame(['1200', '80', '', 'Non calculé'], [$rows[1][5], $rows[1][6], $rows[1][7], $rows[1][8]]);
        $this->assertSame('', $rows[1][4]);
    }

    public function test_an_estimated_cost_is_marked_as_such(): void
    {
        $this->request('2026-12-20 10:00:00', ['cost_status' => AiCostStatus::Estimated]);

        $this->assertSame('Estimé', $this->parse($this->export())[1][8]);
    }

    public function test_a_deleted_account_gives_empty_identity_cells(): void
    {
        $this->request('2026-12-20 10:00:00', ['user_id' => null]);

        $row = $this->parse($this->export())[1];

        $this->assertSame(['', ''], [$row[1], $row[2]]);
    }

    public function test_the_file_never_contains_the_name_of_the_account(): void
    {
        $user = User::factory()->create(['name' => 'Alice Confidentielle', 'email' => 'alice@example.com']);
        $this->request('2026-12-20 10:00:00', ['user_id' => $user->id]);

        $content = $this->export();

        $this->assertStringNotContainsString('Confidentielle', $content);
        $this->assertSame(self::HEADER, $this->parse($content)[0]);
        $this->assertNotContains('Nom', self::HEADER);
    }

    public function test_the_rows_come_in_the_order_they_were_recorded(): void
    {
        $this->request('2026-12-20 10:00:00', ['model' => 'm-1']);
        $this->request('2026-12-21 10:00:00', ['model' => 'm-2']);
        $this->request('2026-12-22 10:00:00', ['model' => 'm-3']);

        $this->assertSame(['m-1', 'm-2', 'm-3'], array_column(array_slice($this->parse($this->export()), 1), 3));
    }

    public function test_an_export_without_any_request_is_the_header_alone(): void
    {
        $this->assertSame([self::HEADER], $this->parse($this->export()));
    }

    // --- Injection de formules et guillemets ---

    public function test_a_formula_in_an_email_or_a_model_name_is_neutralized(): void
    {
        $user = User::factory()->create(['email' => '+evil@example.com']);
        $this->request('2026-12-20 10:00:00', ['user_id' => $user->id, 'model' => '=cmd|\' /C calc\'!A0']);
        $this->request('2026-12-21 10:00:00', ['user_id' => null, 'model' => '@SUM(1+1)']);
        $this->request('2026-12-22 10:00:00', ['user_id' => null, 'model' => '-2+3']);

        $rows = array_slice($this->parse($this->export()), 1);

        $this->assertSame("'+evil@example.com", $rows[0][2]);
        $this->assertSame("'=cmd|' /C calc'!A0", $rows[0][3]);
        $this->assertSame("'@SUM(1+1)", $rows[1][3]);
        $this->assertSame("'-2+3", $rows[2][3]);
        foreach ($rows as $row) {
            foreach ($row as $cell) {
                $this->assertDoesNotMatchRegularExpression('/^[=+\-@\t\r]/', (string) $cell);
            }
        }
    }

    public function test_a_model_name_with_a_semicolon_and_a_quote_stays_in_one_cell(): void
    {
        $this->request('2026-12-20 10:00:00', ['model' => 'mo;del"x']);

        $content = $this->export();
        $row = $this->parse($content)[1];

        $this->assertStringContainsString(';"mo;del""x";', $content);
        $this->assertCount(count(self::HEADER), $row);
        $this->assertSame('mo;del"x', $row[3]);
        $this->assertSame('Répondue', $row[4]);
    }

    public function test_a_model_name_with_a_line_break_stays_in_one_cell(): void
    {
        $this->request('2026-12-20 10:00:00', ['model' => "a\nb"]);

        $rows = $this->parse($this->export());

        $this->assertCount(2, $rows);
        $this->assertSame("a\nb", $rows[1][3]);
    }

    // --- Filtres ---

    public function test_the_default_period_is_the_last_thirty_days_like_the_page(): void
    {
        $this->request('2026-11-29 22:00:00', ['model' => 'avant']);
        $this->request('2026-11-30 10:00:00', ['model' => 'premier jour']);
        $this->request('2026-12-29 11:00:00', ['model' => 'dernier jour']);

        $this->assertSame(['premier jour', 'dernier jour'], array_column(array_slice($this->parse($this->export()), 1), 3));
    }

    public function test_the_period_filter_is_applied_in_paris_days(): void
    {
        $this->request('2026-12-09 22:59:00', ['model' => 'veille']);
        $this->request('2026-12-09 23:00:00', ['model' => 'début']);
        $this->request('2026-12-10 22:59:00', ['model' => 'fin']);
        $this->request('2026-12-10 23:00:00', ['model' => 'lendemain']);

        $models = array_column(array_slice($this->parse($this->export(['du' => '2026-12-10', 'au' => '2026-12-10'])), 1), 3);

        $this->assertSame(['début', 'fin'], $models);
    }

    public function test_the_account_model_status_and_user_filters_are_applied(): void
    {
        $alice = User::factory()->create(['name' => 'Alice', 'email' => 'alice@example.com']);
        $bob = User::factory()->create(['name' => 'Bob', 'email' => 'bob@example.com']);
        $this->request('2026-12-20 10:00:00', ['user_id' => $alice->id, 'model' => 'm-a', 'status' => AnswerOutcome::Answered]);
        $this->request('2026-12-20 11:00:00', ['user_id' => $alice->id, 'model' => 'm-b', 'status' => AnswerOutcome::Failed]);
        $this->request('2026-12-20 12:00:00', ['user_id' => $bob->id, 'model' => 'm-a', 'status' => AnswerOutcome::Answered]);

        $emailsOf = fn (array $query): array => array_column(array_slice($this->parse($this->export($query)), 1), 2);

        $this->assertSame(['alice@example.com', 'alice@example.com'], $emailsOf(['compte' => (string) $alice->id]));
        $this->assertSame(['alice@example.com', 'bob@example.com'], $emailsOf(['modele' => 'm-a']));
        $this->assertSame(['alice@example.com'], $emailsOf(['statut' => 'failed']));
        $this->assertSame(['bob@example.com'], $emailsOf(['utilisateur' => 'bob@']));
        $this->assertSame(['alice@example.com'], $emailsOf(['compte' => (string) $alice->id, 'modele' => 'm-a', 'statut' => 'answered']));
    }

    public function test_the_export_holds_exactly_the_requests_the_page_counts_for_the_same_filters(): void
    {
        foreach (range(1, 7) as $day) {
            $this->request('2026-12-0'.$day.' 10:00:00', ['model' => $day % 2 === 0 ? 'm-a' : 'm-b']);
        }

        $query = ['du' => '2026-12-02', 'au' => '2026-12-06', 'modele' => 'm-a'];
        $filters = app(AiCostFilterReader::class)->readQuery($query)['filters'];

        $this->assertCount(app(AiCostReport::class)->totals($filters)->requests, array_slice($this->parse($this->export($query)), 1));
        $this->assertSame(3, app(AiCostReport::class)->totals($filters)->requests);
    }

    public function test_an_invalid_filter_is_ignored_like_on_the_page_and_the_file_is_still_served(): void
    {
        $this->request();

        $rows = $this->parse($this->export(['statut' => 'inconnu', 'du' => 'pas-une-date', 'compte' => 'abc']));

        $this->assertCount(2, $rows);
    }

    public function test_a_filter_sent_as_an_array_does_not_break_the_export(): void
    {
        $this->request();

        $response = $this->actingAs($this->admin)->get(route('admin.ai-costs.export').'?du[]=2026-12-01&modele[a]=b');

        $response->assertOk();
        $this->assertCount(2, $this->parse($response->streamedContent()));
    }

    public function test_the_file_name_gives_the_period_of_the_filters(): void
    {
        $this->request();

        $this->actingAs($this->admin)
            ->get(route('admin.ai-costs.export', ['du' => '2026-12-01', 'au' => '2026-12-15']))
            ->assertDownload('couts-ia_2026-12-01_2026-12-15.csv');
    }

    // --- Accès ---

    public function test_a_guest_is_sent_to_the_login_page(): void
    {
        $this->get(route('admin.ai-costs.export'))->assertRedirect(route('login'));
    }

    public function test_a_regular_user_is_refused(): void
    {
        $this->actingAs(User::factory()->create())->get(route('admin.ai-costs.export'))->assertForbidden();
    }

    public function test_a_deactivated_administrator_is_logged_out_and_gets_no_file(): void
    {
        $this->actingAs(User::factory()->admin()->inactive()->create())
            ->get(route('admin.ai-costs.export'))
            ->assertRedirect(route('login'));

        $this->assertGuest();
        $this->assertSame(0, ActivityLog::query()->where('action', ActivityAction::AdminAiCostsExported->value)->count());
    }

    public function test_a_refused_request_leaves_no_trace_in_the_activity_log(): void
    {
        $this->actingAs(User::factory()->create())->get(route('admin.ai-costs.export'))->assertForbidden();

        $this->assertSame(0, ActivityLog::query()->where('action', ActivityAction::AdminAiCostsExported->value)->count());
    }

    public function test_the_export_is_rate_limited_per_administrator(): void
    {
        RateLimiter::clear('ai-cost-export|'.$this->admin->id);

        for ($attempt = 0; $attempt < AdminExportAiCostsController::REQUESTS_PER_MINUTE; $attempt++) {
            $this->actingAs($this->admin)->get(route('admin.ai-costs.export'))->assertOk()->streamedContent();
        }

        $this->actingAs($this->admin)->get(route('admin.ai-costs.export'))->assertTooManyRequests();
    }

    // --- Journal ---

    public function test_each_export_writes_one_line_in_the_activity_log_without_filters_or_subject(): void
    {
        $this->request();

        $this->export(['modele' => 'llama3.2', 'utilisateur' => 'alice@']);

        $log = ActivityLog::query()->where('action', ActivityAction::AdminAiCostsExported->value)->sole();
        $this->assertSame($this->admin->id, $log->user_id);
        $this->assertNull($log->subject_type);
        $this->assertNull($log->subject_id);
        $this->assertNull($log->subject_label);
        $this->assertStringNotContainsString('alice', json_encode($log->getAttributes(), JSON_THROW_ON_ERROR));
        $this->assertSame('Admin : export des coûts IA', ActivityAction::AdminAiCostsExported->label());
    }

    // --- Taille ---

    public function test_an_export_above_the_row_limit_is_refused_with_a_clear_message_and_no_log_line(): void
    {
        $this->app->instance(AiCostExporter::class, new AiCostExporter(new AiCostReport, maxRows: 2));
        foreach (range(1, 3) as $hour) {
            $this->request('2026-12-20 1'.$hour.':00:00');
        }

        $response = $this->actingAs($this->admin)->get(route('admin.ai-costs.export', ['modele' => 'llama3.2']));

        $response->assertRedirect(route('admin.ai-costs.index', ['modele' => 'llama3.2']));
        $response->assertSessionHas(AiCostExporter::REFUSAL_FLASH_KEY, fn (string $message): bool => str_contains($message, '2')
            && str_contains($message, '3')
            && str_contains($message, 'période'));
        $this->assertSame(0, ActivityLog::query()->where('action', ActivityAction::AdminAiCostsExported->value)->count());
    }

    public function test_an_export_at_exactly_the_limit_is_served(): void
    {
        $this->app->instance(AiCostExporter::class, new AiCostExporter(new AiCostReport, maxRows: 3));
        foreach (range(1, 3) as $hour) {
            $this->request('2026-12-20 1'.$hour.':00:00');
        }

        $this->assertCount(4, $this->parse($this->export()));
    }

    public function test_the_default_limit_is_one_hundred_thousand_rows(): void
    {
        $this->assertSame(100_000, AiCostExporter::MAX_ROWS);
        $this->assertSame(100_000, app(AiCostExporter::class)->maxRows);
    }

    public function test_the_number_of_queries_depends_on_the_chunks_not_on_the_rows(): void
    {
        $users = User::factory()->count(5)->create();
        foreach (range(1, 25) as $index) {
            $this->request('2026-12-20 10:00:00', ['user_id' => $users[$index % 5]->id]);
        }

        $filters = app(AiCostFilterReader::class)->readQuery([])['filters'];
        $exporter = new AiCostExporter(new AiCostReport, chunkSize: 10);

        DB::enableQueryLog();
        $handle = fopen('php://memory', 'r+');
        $exporter->write($handle, $filters);
        fclose($handle);
        $queries = DB::getQueryLog();
        DB::disableQueryLog();

        // 25 lignes en paquets de 10 : trois paquets, chacun avec le chargement groupé de ses comptes.
        $this->assertLessThanOrEqual(6, count($queries));
        $userQueries = array_filter($queries, fn (array $query): bool => str_contains($query['query'], 'from `users`'));
        $this->assertLessThanOrEqual(3, count($userQueries));
    }

    // --- Page ---

    public function test_the_page_links_to_the_export_with_the_current_filters(): void
    {
        $this->request();

        $this->actingAs($this->admin)
            ->get(route('admin.ai-costs.index', ['modele' => 'llama3.2', 'statut' => 'answered']))
            ->assertOk()
            ->assertSee('Exporter en CSV')
            ->assertSee(e(route('admin.ai-costs.export', [
                'du' => '2026-11-30',
                'au' => '2026-12-29',
                'modele' => 'llama3.2',
                'statut' => 'answered',
            ])), false);
    }

    public function test_the_page_does_not_offer_the_export_when_there_is_nothing_to_export(): void
    {
        $this->actingAs($this->admin)->get(route('admin.ai-costs.index'))->assertOk()->assertDontSee('Exporter en CSV');
    }

    public function test_the_page_replaces_the_link_with_an_explanation_above_the_limit(): void
    {
        $this->app->instance(AiCostExporter::class, new AiCostExporter(new AiCostReport, maxRows: 2));
        foreach (range(1, 3) as $hour) {
            $this->request('2026-12-20 1'.$hour.':00:00');
        }

        $this->actingAs($this->admin)
            ->get(route('admin.ai-costs.index'))
            ->assertOk()
            ->assertDontSee('Exporter en CSV')
            ->assertSee('Trop de requêtes pour un export');
    }

    public function test_the_page_shows_the_refusal_sent_by_the_export_once(): void
    {
        $this->request();

        $this->actingAs($this->admin)
            ->withSession([AiCostExporter::REFUSAL_FLASH_KEY => 'Export refusé : trop de lignes.'])
            ->get(route('admin.ai-costs.index'))
            ->assertSee('Export refusé')
            ->assertSessionMissing(AiCostExporter::REFUSAL_FLASH_KEY);
    }
}
