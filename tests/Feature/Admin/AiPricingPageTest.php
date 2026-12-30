<?php

namespace Tests\Feature\Admin;

use App\Enums\ActivityAction;
use App\Enums\ActivitySubject;
use App\Livewire\Admin\AiPricingIndex;
use App\Models\ActivityLog;
use App\Models\AiPricing;
use App\Models\AiRequest;
use App\Models\User;
use App\Services\AiPriceList;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Page admin de la grille tarifaire de l'IA (tâche 22.2). Le temps est figé au 29/12/2026 12:00 UTC
 * (13:00 à Paris) : « maintenant » est connu, et la date d'effet se compare à lui.
 */
class AiPricingPageTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(CarbonImmutable::parse('2026-12-29 12:00:00', 'UTC'));
        // La migration de la tâche 22.1 insère la grille initiale : chaque test part d'une grille vide (le modèle refuse delete()).
        DB::table('ai_pricing')->delete();
        config(['ai.llm.model' => 'llama3.2', 'ai.embeddings.model' => 'nomic-embed-text']);
        $this->admin = User::factory()->admin()->create();
    }

    private function page(?User $user = null): Testable
    {
        return Livewire::actingAs($user ?? $this->admin)->test(AiPricingIndex::class);
    }

    private function line(string $model, int $input, int $output, string $effectiveFrom = '2026-01-01 00:00:00'): AiPricing
    {
        return AiPricing::factory()->create([
            'model' => $model,
            'input_price_micros' => $input,
            'output_price_micros' => $output,
            'effective_from' => CarbonImmutable::parse($effectiveFrom, 'UTC'),
        ]);
    }

    private function fill(Testable $page, string $model, string $input, string $output, ?string $date = null): Testable
    {
        $page->set('model', $model)->set('inputPrice', $input)->set('outputPrice', $output);

        return $date === null ? $page : $page->set('effectiveFrom', $date);
    }

    // --- Accès ---

    public function test_a_regular_user_cannot_open_the_component(): void
    {
        $this->page(User::factory()->create())->assertForbidden();
    }

    public function test_a_deactivated_admin_cannot_open_the_component(): void
    {
        $this->page(User::factory()->admin()->inactive()->create())->assertForbidden();
    }

    public function test_an_admin_demoted_while_the_page_is_open_cannot_save(): void
    {
        User::factory()->admin()->create();
        $page = $this->page();
        $this->admin->forceFill(['role' => 'user'])->save();

        $page->call('save')->assertForbidden();
        $this->assertSame(0, AiPricing::query()->count());
    }

    public function test_the_page_route_is_reserved_to_admins(): void
    {
        $this->get(route('admin.ai-pricing.index'))->assertRedirect(route('login'));
        $this->actingAs(User::factory()->create())->get(route('admin.ai-pricing.index'))->assertForbidden();
        $this->actingAs($this->admin)->get(route('admin.ai-pricing.index'))->assertOk()->assertSee('Tarifs de l’IA');
    }

    // --- Affichage ---

    public function test_the_form_starts_with_now_in_the_display_timezone_and_empty_prices(): void
    {
        $this->page()
            ->assertSet('model', '')
            ->assertSet('inputPrice', '')
            ->assertSet('outputPrice', '')
            ->assertSet('effectiveFrom', '2026-12-29T13:00');
    }

    public function test_the_form_gives_the_focus_to_its_first_invalid_field_after_a_refused_submit(): void
    {
        $html = (string) $this->page()->html();
        $script = (string) file_get_contents(resource_path('js/app.js'));

        $this->assertStringContainsString('x-data="focusFirstInvalid"', $html);
        $this->assertStringContainsString('x-on:submit="watchSubmit"', $html);
        $this->assertStringContainsString("Alpine.data('focusFirstInvalid', focusFirstInvalid)", $script);
        $this->assertStringContainsString('[aria-invalid="true"]', $script);
        $this->assertStringContainsString("Livewire.hook('commit'", $script);
    }

    public function test_the_page_says_the_cost_is_for_generation_only(): void
    {
        $this->page()->assertSee('génération seulement')->assertSee('estimation');
    }

    public function test_the_current_prices_and_the_history_show_each_state(): void
    {
        $this->line('llama3.2', 430_000, 1_540_000, '2026-01-01 00:00:00');
        $this->line('llama3.2', 500_000, 1_600_000, '2026-06-01 00:00:00');
        $this->line('llama3.2', 600_000, 1_700_000, '2027-03-01 00:00:00');

        $this->page()
            ->assertSee('En vigueur')
            ->assertSee('Remplacé')
            ->assertSee('À venir')
            ->assertSee('0,50')
            ->assertSee('0,43');
    }

    public function test_the_history_is_paginated_by_twenty(): void
    {
        foreach (range(1, 25) as $day) {
            $this->line('modele-'.$day, 100_000, 200_000);
        }

        $this->page()->assertViewHas('history', fn ($history): bool => $history->count() === 20 && $history->total() === 25);
    }

    public function test_the_number_of_queries_does_not_depend_on_the_number_of_lines(): void
    {
        $this->line('a', 1, 1);
        DB::enableQueryLog();
        $this->page();
        $few = count(DB::getQueryLog());

        foreach (range(1, 40) as $i) {
            $this->line('modele-'.$i, 1, 1);
        }
        DB::flushQueryLog();
        $this->page();
        $many = count(DB::getQueryLog());

        $this->assertSame($few, $many);
    }

    // --- Alerte « modèle sans prix » ---

    public function test_a_warning_is_shown_when_the_configured_model_has_no_price(): void
    {
        $this->page()->assertSee('Aucun prix en vigueur pour llama3.2');
    }

    public function test_no_warning_when_the_configured_model_has_a_price(): void
    {
        $this->line('llama3.2', 430_000, 1_540_000);

        $this->page()->assertDontSee('Aucun prix en vigueur pour llama3.2');
    }

    public function test_a_price_that_only_starts_later_does_not_count_as_in_force(): void
    {
        $this->line('llama3.2', 430_000, 1_540_000, '2027-03-01 00:00:00');

        $this->page()->assertSee('Aucun prix en vigueur pour llama3.2');
    }

    public function test_the_warning_button_fills_the_form_with_the_configured_model(): void
    {
        $this->page()->call('defineMissingPrice')->assertSet('model', 'llama3.2')->assertSet('inputPrice', '');
    }

    // --- Préremplissage ---

    public function test_editing_a_line_fills_the_form_with_its_prices_and_now(): void
    {
        $line = $this->line('llama3.2', 430_000, 1_540_000);

        $this->page()
            ->call('edit', $line->id)
            ->assertSet('model', 'llama3.2')
            ->assertSet('inputPrice', '0,43')
            ->assertSet('outputPrice', '1,54')
            ->assertSet('effectiveFrom', '2026-12-29T13:00');
    }

    public function test_typing_a_known_model_fills_its_current_prices_when_the_fields_are_empty(): void
    {
        $this->line('llama3.2', 430_000, 1_540_000);

        $this->page()->set('model', 'LLAMA3.2:latest')->assertSet('inputPrice', '0,43')->assertSet('outputPrice', '1,54');
    }

    public function test_typing_a_known_model_never_overwrites_what_was_typed(): void
    {
        $this->line('llama3.2', 430_000, 1_540_000);

        $this->page()->set('inputPrice', '9')->set('model', 'llama3.2')->assertSet('inputPrice', '9')->assertSet('outputPrice', '');
    }

    public function test_a_new_model_starts_with_empty_price_fields(): void
    {
        $this->page()->set('model', 'mistral:7b')->assertSet('inputPrice', '')->assertSet('outputPrice', '');
    }

    public function test_the_preview_shows_the_cost_of_a_typical_question(): void
    {
        $page = $this->page()->set('inputPrice', '0,43')->set('outputPrice', '1,54');

        // 1 150 tokens lus et 45 écrits : 564 micro-euros.
        $page->assertSee('0,000564');
    }

    public function test_the_preview_is_absent_while_the_prices_are_not_valid(): void
    {
        $this->page()->set('inputPrice', 'abc')->set('outputPrice', '1,54')->assertDontSee('0,000');
    }

    // --- Enregistrement ---

    public function test_a_price_for_a_new_model_is_saved_in_exact_micro_euros(): void
    {
        $this->fill($this->page(), ' Mistral:7B ', '0,29', '4,35')
            ->call('save')
            ->assertHasNoErrors()
            ->assertSet('model', '')
            ->assertSet('inputPrice', '')
            ->assertSee('Prix enregistré');

        $line = AiPricing::query()->where('model', 'mistral:7b')->firstOrFail();
        $this->assertSame(290_000, $line->input_price_micros);
        $this->assertSame(4_350_000, $line->output_price_micros);
        $this->assertSame('EUR', $line->currency);
        $this->assertTrue($line->effective_from->equalTo(now()));
    }

    public function test_changing_a_price_adds_a_line_and_leaves_the_old_line_and_the_past_costs_alone(): void
    {
        $old = $this->line('llama3.2', 430_000, 1_540_000);
        $request = AiRequest::factory()->create(['ai_pricing_id' => $old->id, 'estimated_cost_micros' => 564]);
        $this->travel(1)->minute();

        $this->fill($this->page(), 'llama3.2', '0,50', '1,60')->call('save')->assertHasNoErrors();

        $this->assertSame(2, AiPricing::query()->where('model', 'llama3.2')->count());
        $old->refresh();
        $this->assertSame(430_000, $old->input_price_micros);
        $this->assertSame(1_540_000, $old->output_price_micros);
        $request->refresh();
        $this->assertSame(564, $request->estimated_cost_micros);
        $this->assertSame($old->id, $request->ai_pricing_id);
        $this->assertSame(500_000, app(AiPriceList::class)->priceFor('llama3.2', now())?->input_price_micros);
        $this->assertSame(430_000, app(AiPriceList::class)->priceFor('llama3.2', now()->subMinute())?->input_price_micros);
    }

    public function test_a_future_effective_date_is_kept_in_utc_and_not_applied_yet(): void
    {
        $this->line('llama3.2', 430_000, 1_540_000);

        $this->fill($this->page(), 'llama3.2', '0,50', '1,60', '2027-01-15T10:00')->call('save')->assertHasNoErrors();

        $future = AiPricing::query()->where('input_price_micros', 500_000)->firstOrFail();
        $this->assertSame('2027-01-15 09:00:00', $future->effective_from->utc()->format('Y-m-d H:i:s'));
        $this->assertSame(430_000, app(AiPriceList::class)->priceFor('llama3.2', now())?->input_price_micros);
    }

    public function test_an_empty_date_means_now(): void
    {
        $this->fill($this->page(), 'mistral:7b', '1', '2', '')->call('save')->assertHasNoErrors();

        $this->assertTrue(AiPricing::query()->firstOrFail()->effective_from->equalTo(now()));
    }

    public function test_a_date_a_few_minutes_old_is_the_now_of_the_form_and_is_stored_as_now(): void
    {
        // Le champ était prérempli à 12:57 (Paris) ; à l'envoi il est 13:00 : trois minutes d'écart tolérées.
        $this->fill($this->page(), 'mistral:7b', '1', '2', '2026-12-29T12:57')->call('save')->assertHasNoErrors();

        $this->assertTrue(AiPricing::query()->firstOrFail()->effective_from->equalTo(now()));
    }

    public function test_the_past_is_refused_with_a_clear_message(): void
    {
        $this->line('llama3.2', 430_000, 1_540_000);

        $this->fill($this->page(), 'llama3.2', '0,50', '1,60', '2026-12-29T12:00')
            ->call('save')
            ->assertHasErrors(['effectiveFrom'])
            ->assertSee('La date d’effet ne peut pas être dans le passé.');
        $this->assertSame(1, AiPricing::query()->count());
    }

    public function test_the_past_is_refused_even_after_the_last_line_of_the_model(): void
    {
        $this->line('llama3.2', 430_000, 1_540_000, '2026-02-01 00:00:00');

        $this->fill($this->page(), 'llama3.2', '0,50', '1,60', '2026-06-01T10:00')->call('save')->assertHasErrors(['effectiveFrom']);
        $this->assertSame(1, AiPricing::query()->count());
    }

    /**
     * @return array<string, array{string, string, string, ?string, string, string}>
     */
    public static function invalidForms(): array
    {
        return [
            'modèle vide' => ['', '1', '2', null, 'model', 'Indiquez le nom du modèle.'],
            'modèle avec espace' => ['deux mots', '1', '2', null, 'model', 'ne peut contenir que'],
            'modèle avec guillemet' => ["llama'3", '1', '2', null, 'model', 'ne peut contenir que'],
            'modèle trop long' => [str_repeat('a', 256), '1', '2', null, 'model', '255 caractères'],
            'modèle des embeddings' => ['nomic-embed-text:latest', '1', '2', null, 'model', 'La préparation de la recherche n’est pas comptée'],
            'prix d’entrée vide' => ['m', '', '2', null, 'inputPrice', 'Indiquez le prix d’entrée'],
            'prix de sortie vide' => ['m', '1', '', null, 'outputPrice', 'Indiquez le prix de sortie'],
            'prix en lettres' => ['m', 'abc', '2', null, 'inputPrice', 'un montant en euros'],
            'prix négatif' => ['m', '-1', '2', null, 'inputPrice', 'un montant en euros'],
            'prix sept décimales' => ['m', '1', '0,0000001', null, 'outputPrice', 'six décimales au plus'],
            'prix nul' => ['m', '0', '2', null, 'inputPrice', 'Le prix d’entrée doit être supérieur à zéro'],
            'prix de sortie nul' => ['m', '1', '0,00', null, 'outputPrice', 'doit être supérieur à zéro'],
            'prix trop élevé' => ['m', '1000,01', '2', null, 'inputPrice', 'ne peut pas dépasser 1'],
            'date illisible' => ['m', '1', '2', 'pas une date', 'effectiveFrom', 'La date d’effet n’est pas valide.'],
            'date impossible' => ['m', '1', '2', '2027-02-31T10:00', 'effectiveFrom', 'La date d’effet n’est pas valide.'],
            'date trop lointaine' => ['m', '1', '2', '2028-01-15T10:00', 'effectiveFrom', 'ne peut pas dépasser un an'],
        ];
    }

    #[DataProvider('invalidForms')]
    public function test_an_invalid_form_is_refused_with_a_french_message_and_writes_nothing(string $model, string $input, string $output, ?string $date, string $field, string $message): void
    {
        $this->fill($this->page(), $model, $input, $output, $date)
            ->call('save')
            ->assertHasErrors([$field])
            ->assertSee($message);

        $this->assertSame(0, AiPricing::query()->count());
        $this->assertSame(0, ActivityLog::query()->where('action', ActivityAction::AdminAiPriceAdded->value)->count());
    }

    public function test_the_maximum_price_is_accepted(): void
    {
        $this->fill($this->page(), 'm', '1000', '1 000,00')->call('save')->assertHasNoErrors();

        $this->assertSame(1_000_000_000, AiPricing::query()->firstOrFail()->input_price_micros);
    }

    public function test_the_same_prices_as_the_ones_in_force_are_refused(): void
    {
        $this->line('llama3.2', 430_000, 1_540_000);

        $this->fill($this->page(), 'llama3.2', '0,43', '1,54')
            ->call('save')
            ->assertHasErrors(['inputPrice'])
            ->assertSee('déjà ceux en vigueur');
        $this->assertSame(1, AiPricing::query()->count());
    }

    public function test_the_same_prices_are_accepted_when_another_price_is_in_force_at_that_date(): void
    {
        $this->line('llama3.2', 430_000, 1_540_000);

        $this->fill($this->page(), 'llama3.2', '0,50', '1,60', '2027-01-15T10:00')->call('save')->assertHasNoErrors();
        $this->fill($this->page(), 'llama3.2', '0,43', '1,54', '2027-06-15T10:00')->call('save')->assertHasNoErrors();

        $this->assertSame(3, AiPricing::query()->count());
    }

    // --- Journal ---

    public function test_each_change_writes_one_log_line_without_model_or_amounts(): void
    {
        $this->fill($this->page(), 'secret-model:7b', '0,29', '4,35')->call('save')->assertHasNoErrors();

        $log = ActivityLog::query()->where('action', ActivityAction::AdminAiPriceAdded->value)->sole();
        $line = AiPricing::query()->sole();
        $this->assertSame($this->admin->id, $log->user_id);
        $this->assertSame(ActivitySubject::AiPricing, $log->subject_type);
        $this->assertSame($line->id, $log->subject_id);
        $this->assertNull($log->subject_label);

        $row = json_encode($log->getAttributes(), JSON_THROW_ON_ERROR);
        foreach (['secret-model', '290000', '4350000', '0,29', '4,35'] as $forbidden) {
            $this->assertStringNotContainsString($forbidden, $row);
        }
    }

    public function test_the_log_page_shows_the_line_number_and_nothing_else(): void
    {
        $this->fill($this->page(), 'secret-model:7b', '0,29', '4,35')->call('save');
        $line = AiPricing::query()->sole();

        $this->actingAs($this->admin)
            ->get(route('admin.activity.index'))
            ->assertOk()
            ->assertSee('Ligne n° '.$line->id.' de la grille')
            ->assertDontSee('secret-model');
    }

    // --- Limite ---

    public function test_the_thirty_first_action_of_the_minute_is_refused(): void
    {
        $page = $this->page();

        foreach (range(1, 30) as $attempt) {
            $page->set('model', '')->call('save')->assertHasErrors(['model']);
        }

        $page->call('save')->assertHasErrors(['action']);
    }
}
