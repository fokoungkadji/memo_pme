<?php

namespace Tests\Feature;

use App\Enums\IndexingStatus;
use App\Enums\MessageRole;
use App\Enums\MessageStatus;
use App\Livewire\Admin\ShowDocument as AdminShowDocument;
use App\Livewire\Admin\ShowUser;
use App\Livewire\Documents\DocumentIndex;
use App\Livewire\Documents\ShowDocument;
use App\Livewire\Documents\UploadDocument;
use App\Livewire\Profile\DeleteAccount;
use App\Models\Conversation;
use App\Models\Document;
use App\Models\DocumentChunk;
use App\Models\Invoice;
use App\Models\Message;
use App\Models\MessageSource;
use App\Models\Purchase;
use App\Models\User;
use App\Notifications\InvoiceIssuedNotification;
use App\Services\AdminStatistics;
use App\Services\InvoiceService;
use App\Services\OfferCatalog;
use App\Services\PurchaseService;
use App\Services\Rag\Answering\MessageSourceReader;
use App\Services\Rag\IndexingStatistics;
use App\Support\DocumentProgress;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Corrections de la recette finale de l'interface (tâche 14.4). Le numéro cité par chaque
 * test renvoie à la liste des écarts du compte rendu docs/comptes-rendus/14.4.md.
 */
class FinalReviewTest extends TestCase
{
    use RefreshDatabase;

    private const string NBSP = "\u{00A0}";

    /**
     * Écarts 1 à 4, 9, 17 et 27 : cibles tactiles d'au moins 44 px sur mobile.
     *
     * @return array<string, array{string, string}>
     */
    public static function touchTargets(): array
    {
        return [
            'thème' => ['components/theme-picker.blade.php', 'grid size-11 place-items-center rounded-md'],
            'retour à l’accueil' => ['components/error-page.blade.php', 'min-h-11'],
            'connexion' => ['livewire/auth/login.blade.php', 'flex min-h-11 items-center gap-2'],
            'mot de passe oublié' => ['livewire/auth/login.blade.php', "route('password.request') }}\" class=\"link link-tap"],
            'créer un compte' => ['livewire/auth/login.blade.php', "route('register') }}\" class=\"link link-tap"],
            'retour à la connexion' => ['livewire/auth/forgot-password.blade.php', "route('login') }}\" class=\"link link-tap"],
            'se déconnecter' => ['livewire/auth/verify-email.blade.php', 'inline-flex min-h-11 items-center rounded-md'],
            'mes documents' => ['livewire/documents/show-document.blade.php', 'min-h-11'],
            'modifier dans mon profil' => ['livewire/credits/checkout.blade.php', "route('profile') }}\" class=\"link link-tap"],
            'retour aux achats' => ['livewire/credits/checkout.blade.php', "route('credits.index') }}\" class=\"link link-tap"],
            'voir ses documents' => ['livewire/admin/show-user.blade.php', "['proprietaire' => \$account->id]) }}\" class=\"link link-tap"],
            'voir ses achats' => ['livewire/admin/show-user.blade.php', "route('admin.purchases.index', ['compte' => \$account->id]) }}\" class=\"link link-tap"],
            'tout le journal' => ['livewire/admin/show-user.blade.php', "route('admin.activity.index', ['compte' => \$account->id]) }}\" class=\"link link-tap"],
            'journal, compte' => ['livewire/admin/partials/log-user.blade.php', 'link-tap'],
            'journal, cible' => ['livewire/admin/partials/log-subject.blade.php', 'link-tap'],
            'achats, compte' => ['livewire/admin/purchase-index.blade.php', 'link-tap'],
        ];
    }

    #[DataProvider('touchTargets')]
    public function test_small_links_and_buttons_are_at_least_44_pixels_high_on_mobile(string $view, string $expected): void
    {
        $this->assertStringContainsString($expected, $this->viewSource($view));
    }

    /**
     * Écart 5 : après une erreur du serveur, le focus va au premier champ en erreur.
     */
    public function test_every_livewire_form_moves_the_focus_to_the_first_invalid_field(): void
    {
        $checked = 0;

        foreach (glob(resource_path('views/livewire/*/*.blade.php')) ?: [] as $path) {
            preg_match_all('/<form\b[^<]*?wire:submit="[a-zA-Z]+".*?novalidate.*?>/s', (string) file_get_contents($path), $forms);

            foreach ($forms[0] as $form) {
                $checked++;
                $this->assertStringContainsString('watchSubmit', $form, basename($path).' : formulaire sans retour du focus');
            }
        }

        $this->assertGreaterThanOrEqual(10, $checked);
    }

    /**
     * Écart 6 : sans fichier accepté, le titre n'est pas réclamé en plus.
     */
    public function test_a_missing_file_does_not_also_ask_for_a_title(): void
    {
        Storage::fake('documents');

        Livewire::actingAs(User::factory()->create())
            ->test(UploadDocument::class)
            ->call('save')
            ->assertHasErrors('file')
            ->assertHasNoErrors('title');
    }

    /**
     * Écarts 8, 10, 16, 25, 26 (320 px) et 22 à 24 (tableaux écrasés).
     *
     * @return array<string, array{string, string}>
     */
    public static function narrowLayouts(): array
    {
        return [
            'nom d’origine' => ['livewire/documents/document-index.blade.php', 'mt-1 wrap-anywhere text-sm text-muted'],
            'badge de préparation' => ['livewire/documents/show-document.blade.php', 'flex flex-wrap items-start justify-between'],
            'bouton Reprendre' => ['livewire/credits/credits-page.blade.php', 'flex flex-wrap items-center gap-3'],
            'tuile' => ['components/stat.blade.php', 'text-lg font-semibold tabular-nums wrap-anywhere min-[400px]:text-2xl'],
            'coûts par jour' => ['livewire/admin/ai-cost-index.blade.php', 'px-2 py-2 text-right sm:px-3'],
            'utilisateurs, nom' => ['livewire/admin/user-index.blade.php', 'table-main-cell'],
            'utilisateurs, cartes' => ['livewire/admin/user-index.blade.php', 'mt-3 space-y-3 xl:hidden'],
            'documents, titre' => ['livewire/admin/document-index.blade.php', 'table-main-cell'],
            'documents, cartes' => ['livewire/admin/document-index.blade.php', 'mt-3 space-y-3 xl:hidden'],
            'journal, cible' => ['livewire/admin/activity-log-index.blade.php', 'table-main-cell'],
            'journal, cartes' => ['livewire/admin/activity-log-index.blade.php', 'mt-3 space-y-3 xl:hidden'],
            'achats, offre' => ['livewire/admin/purchase-index.blade.php', 'table-main-cell'],
        ];
    }

    #[DataProvider('narrowLayouts')]
    public function test_narrow_screens_wrap_instead_of_overflowing_or_crushing_a_column(string $view, string $expected): void
    {
        $this->assertStringContainsString($expected, $this->viewSource($view));
    }

    /**
     * Écart 11 : worker arrêté, la page ne promet plus de se mettre à jour et le dit.
     */
    public function test_a_document_never_read_stops_refreshing_and_says_it_is_late(): void
    {
        $user = User::factory()->create();
        $document = Document::factory()->for($user)->pending()->create();

        Livewire::actingAs($user)->test(ShowDocument::class, ['document' => $document->id])
            ->assertSeeHtml('wire:poll')
            ->assertDontSee('plus de temps que prévu');

        $this->travel(11)->minutes();

        Livewire::actingAs($user)->test(ShowDocument::class, ['document' => $document->id])
            ->assertDontSeeHtml('wire:poll')
            ->assertSee('plus de temps que prévu')
            ->assertDontSee('Cette page se met à jour toute seule');
    }

    /**
     * Écart 11, côté administration : les documents qui attendent depuis plus de 10 minutes.
     */
    public function test_documents_waiting_for_more_than_ten_minutes_are_counted(): void
    {
        Document::factory()->pending()->create();
        Document::factory()->create(['indexing_status' => IndexingStatus::Pending]);
        Document::factory()->indexed()->create();
        Document::factory()->failed()->create();

        $statistics = app(IndexingStatistics::class);
        $this->assertSame(0, $statistics->waitingTooLong());

        $this->travel(11)->minutes();
        Document::factory()->pending()->create();

        $this->assertSame(2, $statistics->waitingTooLong());
        $this->assertSame(2, app(AdminStatistics::class)->documents()['waitingTooLong']);
    }

    public function test_the_admin_dashboard_warns_when_documents_wait_too_long(): void
    {
        $admin = User::factory()->admin()->create();
        Document::factory()->pending()->create();

        $this->actingAs($admin)->get(route('admin.index'))
            ->assertOk()
            ->assertSee('En attente depuis plus de 10'.self::NBSP.'min')
            ->assertDontSee('est peut-être arrêté');

        $this->travel(11)->minutes();

        $this->actingAs($admin)->get(route('admin.index'))
            ->assertSee('1 document attend depuis plus de 10'.self::NBSP.'minutes')
            ->assertSee('est peut-être arrêté');
    }

    public function test_renaming_a_document_does_not_restart_its_waiting_time(): void
    {
        $document = Document::factory()->create(['indexing_status' => IndexingStatus::Pending]);

        $this->travel(11)->minutes();
        $document->update(['title' => 'Nouveau titre']);

        $this->assertSame(1, app(IndexingStatistics::class)->waitingTooLong());
    }

    public function test_the_admin_dashboard_warns_about_a_stalled_indexing(): void
    {
        $admin = User::factory()->admin()->create();
        Document::factory()->create(['indexing_status' => IndexingStatus::Processing]);

        $this->actingAs($admin)->get(route('admin.index'))->assertDontSee('sans progrès');

        $this->travel(4)->minutes();

        $this->actingAs($admin)->get(route('admin.index'))->assertSee('1 document sans progrès');
    }

    public function test_the_document_list_says_that_a_document_is_late(): void
    {
        $user = User::factory()->create();
        Document::factory()->for($user)->pending()->create();

        Livewire::actingAs($user)->test(DocumentIndex::class)->assertDontSee('Traitement retardé');

        $this->travel(11)->minutes();

        Livewire::actingAs($user)->test(DocumentIndex::class)->assertSee('Traitement retardé');
    }

    public function test_ai_check_warns_about_documents_waiting_too_long(): void
    {
        Document::factory()->pending()->create(['title' => 'Contrat secret']);
        $this->travel(11)->minutes();

        $code = Artisan::call('ai:check', ['--quick' => true]);
        $output = Artisan::output();

        $this->assertSame(0, $code);
        $this->assertStringContainsString('ATTN Documents en attente'.self::NBSP.': 1 document(s) depuis plus de 10 min', $output);
        $this->assertStringNotContainsString('Contrat secret', $output);
    }

    /**
     * Écart 12 : sans signe de vie, l'estimation figée n'est plus affichée.
     */
    public function test_no_time_estimate_is_shown_when_the_indexing_no_longer_progresses(): void
    {
        $document = Document::factory()->create([
            'indexing_status' => IndexingStatus::Processing,
            'indexing_processed' => 60,
            'indexing_total' => 100,
        ]);
        $startedAt = now()->subSeconds(30)->getTimestamp();

        $this->assertNotNull(DocumentProgress::for($document, startedAt: $startedAt)->estimatedSecondsRemaining);

        $this->travel(2)->minutes();

        $this->assertNull(DocumentProgress::for($document, startedAt: $startedAt)->estimatedSecondsRemaining);
    }

    /**
     * Écart 13 : les séparateurs de cellules ne s'affichent pas dans les extraits.
     */
    public function test_source_excerpts_do_not_show_table_separators(): void
    {
        $user = User::factory()->create();
        $document = Document::factory()->for($user)->indexed()->create();
        $content = "| Repas | Plafond |\nMidi | | 28 euros\n| | Soir";
        $chunk = DocumentChunk::factory()->for($document)->create(['content' => $content, 'end_offset' => mb_strlen($content)]);
        $conversation = Conversation::factory()->for($user)->create();
        $answer = Message::factory()->assistant()->for($conversation)->create(['content' => 'Le plafond [1].', 'role' => MessageRole::Assistant]);
        $answer->forceFill(['status' => MessageStatus::Completed])->save();
        $answer->sources()->save(MessageSource::factory()->forChunk($chunk)->make(['citation_number' => 1, 'cited' => true]));

        $sets = app(MessageSourceReader::class)->forMessages($user, new Collection([$answer]));

        $this->assertSame("Repas · Plafond\nMidi · 28 euros\nSoir", $sets[$answer->id]->cited[0]->passage);
    }

    /**
     * Écart 15 : la période de l'abonnement vient de la configuration.
     */
    public function test_the_subscription_period_shown_follows_the_configuration(): void
    {
        config(['billing.subscription.period_months' => 3]);

        $user = User::factory()->create();

        $this->actingAs($user)->get(route('credits.index'))
            ->assertOk()
            ->assertSee('requêtes tous les 3'.self::NBSP.'mois')
            ->assertDontSee('par mois');

        $purchase = app(PurchaseService::class)->start($user, app(OfferCatalog::class)->subscription()->id);

        $this->get(route('credits.checkout', $purchase))
            ->assertOk()
            ->assertSee('tous les 3'.self::NBSP.'mois, renouvelé automatiquement')
            ->assertDontSee('par mois');
    }

    /**
     * Écart 18 : le menu du thème se ferme quand le focus le quitte.
     */
    public function test_the_theme_menu_closes_when_the_focus_leaves_it(): void
    {
        $this->assertStringContainsString('x-on:focusout="closeOnFocusLeave($event)"', $this->viewSource('components/layouts/app.blade.php'));
    }

    /**
     * Écart 20 : l'email d'un renouvellement ne parle pas d'un « achat ».
     */
    public function test_the_renewal_email_says_the_subscription_was_renewed(): void
    {
        $renewal = $this->invoiceMail('Abonnement mensuel (renouvellement)');
        $purchase = $this->invoiceMail('Pack de 50 requêtes');

        $this->assertStringContainsString("Votre abonnement «\u{00A0}Abonnement mensuel\u{00A0}» a été renouvelé", $renewal);
        $this->assertStringNotContainsString('Merci pour votre achat', $renewal);
        $this->assertStringContainsString("Merci pour votre achat «\u{00A0}Pack de 50 requêtes\u{00A0}»", $purchase);
    }

    /**
     * Écart 28 : après la relance, le message prend le focus (le bouton a disparu).
     */
    public function test_the_admin_relaunch_moves_the_focus_to_its_message(): void
    {
        Queue::fake();
        $document = Document::factory()->create(['indexing_status' => IndexingStatus::Failed]);

        Livewire::actingAs(User::factory()->admin()->create())
            ->test(AdminShowDocument::class, ['document' => $document->id])
            ->call('reindex')
            ->assertSeeHtml('x-data="focusOnShow"')
            ->assertSeeHtml('wire:key="reindex-notice-1"');
    }

    /**
     * Écart 29 : annuler une suppression efface l'ancienne erreur.
     */
    public function test_cancelling_a_deletion_clears_the_previous_error(): void
    {
        $admin = User::factory()->admin()->create();
        $account = User::factory()->create();

        Livewire::actingAs($admin)->test(ShowUser::class, ['user' => $account->id])
            ->set('confirmationEmail', 'autre@example.com')
            ->call('deleteAccount')
            ->assertHasErrors('confirmationEmail')
            ->call('cancelDeletion')
            ->assertHasNoErrors()
            ->assertSet('confirmationEmail', '');

        Livewire::actingAs($account)->test(DeleteAccount::class)
            ->set('password', 'mauvais')
            ->call('delete')
            ->assertHasErrors('password')
            ->call('cancelDeletion')
            ->assertHasNoErrors()
            ->assertSet('password', '');
    }

    private function viewSource(string $view): string
    {
        return (string) file_get_contents(resource_path('views/'.$view));
    }

    private function invoiceMail(string $label): string
    {
        $purchase = Purchase::factory()->for(User::factory())->create(['amount_cents' => 1490, 'label' => $label]);
        $service = app(InvoiceService::class);
        $invoice = $service->issue($purchase);
        $this->assertInstanceOf(Invoice::class, $invoice);
        $service->renderPdf($invoice);
        $message = (new InvoiceIssuedNotification($invoice->fresh() ?? $invoice))->toMail(User::factory()->make());

        return implode(' ', $message->introLines);
    }
}
