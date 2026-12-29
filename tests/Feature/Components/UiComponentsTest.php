<?php

namespace Tests\Feature\Components;

use App\Enums\ExtractionStatus;
use App\Enums\Icon;
use Illuminate\View\ViewException;
use Tests\TestCase;

/**
 * Composants Blade communs (resources/views/components) : variantes, accessibilité
 * et couleurs passant uniquement par les variables du thème.
 */
class UiComponentsTest extends TestCase
{
    public function test_a_button_is_a_button_of_type_button_by_default(): void
    {
        $this->blade('<x-button>Enregistrer</x-button>')
            ->assertSee('<button type="button"', false)
            ->assertSee('bg-accent', false)
            ->assertSee('Enregistrer');
    }

    public function test_a_button_keeps_the_type_and_livewire_attributes_it_receives(): void
    {
        $this->blade('<x-button type="submit" wire:loading.attr="disabled" class="w-full">Envoyer</x-button>')
            ->assertSee('type="submit"', false)
            ->assertSee('wire:loading.attr="disabled"', false)
            ->assertSee('w-full', false);
    }

    public function test_button_variants_use_their_own_colours(): void
    {
        $this->blade('<x-button variant="secondary">Annuler</x-button>')
            ->assertSee('border-line-strong', false)
            ->assertDontSee('bg-accent', false);

        $this->blade('<x-button variant="danger">Supprimer</x-button>')
            ->assertSee('bg-danger', false);
    }

    public function test_a_button_with_a_link_is_rendered_as_a_link(): void
    {
        $this->blade('<x-button href="/documents">Mes documents</x-button>')
            ->assertSee('<a href="/documents"', false)
            ->assertDontSee('<button', false);
    }

    public function test_a_small_button_replaces_the_default_size_instead_of_adding_to_it(): void
    {
        $this->blade('<x-button size="sm">Menu</x-button>')
            ->assertSee('min-h-9', false)
            ->assertSee('px-3', false)
            ->assertDontSee('min-h-10', false)
            ->assertDontSee('px-4', false);

        $this->blade('<x-button>Enregistrer</x-button>')
            ->assertSee('min-h-10', false)
            ->assertDontSee('min-h-9', false);
    }

    public function test_an_unknown_button_size_is_refused(): void
    {
        $this->expectException(ViewException::class);

        $this->blade('<x-button size="xl">Oups</x-button>');
    }

    public function test_an_unknown_button_variant_is_refused(): void
    {
        $this->expectException(ViewException::class);

        $this->blade('<x-button variant="rainbow">Oups</x-button>');
    }

    public function test_a_field_links_its_label_help_and_control(): void
    {
        $this->blade('<x-field for="email" label="Adresse email" error="email" help="Celle de votre compte."><x-input type="email" /></x-field>')
            ->assertSee('<label for="email"', false)
            ->assertSee('id="email"', false)
            ->assertSee('id="email-help"', false)
            ->assertSee('aria-describedby="email-help"', false)
            ->assertDontSee('aria-invalid', false)
            ->assertDontSee('role="alert"', false);
    }

    public function test_a_field_shows_its_validation_error_and_marks_the_control_invalid(): void
    {
        $this->withViewErrors(['email' => 'Adresse email invalide.'])
            ->blade('<x-field for="email" label="Adresse email" error="email"><x-input type="email" /></x-field>')
            ->assertSee('aria-invalid="true"', false)
            ->assertSee('aria-describedby="email-error"', false)
            ->assertSee('id="email-error" role="alert"', false)
            ->assertSee('Adresse email invalide.');
    }

    public function test_a_field_ignores_the_errors_of_other_fields(): void
    {
        $this->withViewErrors(['password' => 'Mot de passe trop court.'])
            ->blade('<x-field for="email" label="Adresse email" error="email"><x-input type="email" /></x-field>')
            ->assertDontSee('aria-invalid', false)
            ->assertDontSee('Mot de passe trop court.');
    }

    public function test_an_optional_field_says_so_in_its_label(): void
    {
        $this->blade('<x-field for="description" label="Description" optional><x-input as="textarea" rows="3" /></x-field>')
            ->assertSee('(facultative)')
            ->assertSee('<textarea', false)
            ->assertSee('rows="3"', false);
    }

    public function test_a_file_input_keeps_a_real_focusable_file_control_linked_to_its_label(): void
    {
        $view = $this->blade('<x-field for="doc" label="Fichier" help="TXT ou PDF."><x-file-input wire:model="file" accept=".txt" /></x-field>');

        $view->assertSee('<label for="doc"', false)
            ->assertSee('type="file"', false)
            ->assertSee('id="doc"', false)
            ->assertSee('aria-describedby="doc-help"', false)
            ->assertSee('wire:model="file"', false)
            ->assertSee('accept=".txt"', false)
            // Transparent mais présent : le clavier et les lecteurs d'écran l'atteignent (pas de hidden ni de display: none).
            ->assertSee('opacity-0', false)
            ->assertDontSee('sr-only', false)
            ->assertDontSee(' hidden', false);
    }

    public function test_a_file_input_shows_its_button_and_the_chosen_file_name_without_cutting_it(): void
    {
        $this->blade('<x-field for="doc" label="Fichier"><x-file-input /></x-field>')
            ->assertSee('Choisir un fichier')
            ->assertSee('Aucun fichier choisi')
            ->assertSee('x-data="fileInput"', false)
            ->assertSee('x-on:file-input-reset.window="forget($event)"', false)
            ->assertSee('border-line-strong', false)
            ->assertSee('[overflow-wrap:anywhere]', false)
            ->assertDontSee('truncate', false)
            ->assertDontSee('file:', false);
    }

    public function test_a_file_input_with_an_error_is_marked_invalid(): void
    {
        $this->withViewErrors(['file' => 'Ce format n’est pas autorisé.'])
            ->blade('<x-field for="doc" label="Fichier" error="file"><x-file-input /></x-field>')
            ->assertSee('aria-invalid="true"', false)
            ->assertSee('aria-describedby="doc-error"', false);
    }

    public function test_an_input_can_be_a_select_with_its_options(): void
    {
        $this->blade('<x-field for="sort" label="Trier"><x-input as="select"><option value="newest">Plus récents</option></x-input></x-field>')
            ->assertSee('<select', false)
            ->assertSee('<option value="newest">Plus récents</option>', false);
    }

    public function test_success_and_information_messages_are_polite_status_messages(): void
    {
        $this->blade('<x-alert type="success">Document déposé.</x-alert>')
            ->assertSee('role="status"', false)
            ->assertSee('bg-success-soft', false)
            ->assertSee('Document déposé.');

        $this->blade('<x-alert type="info">Pour information.</x-alert>')
            ->assertSee('role="status"', false);
    }

    public function test_error_and_warning_messages_are_alerts(): void
    {
        $this->blade('<x-alert type="error">Échec.</x-alert>')
            ->assertSee('role="alert"', false)
            ->assertSee('bg-danger-soft', false);

        $this->blade('<x-alert type="warning">Lien expiré.</x-alert>')
            ->assertSee('role="alert"', false)
            ->assertSee('bg-warning-soft', false);
    }

    public function test_a_message_role_can_be_overridden(): void
    {
        $this->blade('<x-alert type="warning" role="status">Email non validé.</x-alert>')
            ->assertSee('role="status"', false)
            ->assertDontSee('role="alert"', false);
    }

    public function test_each_extraction_status_has_its_own_badge_tone(): void
    {
        $expectedTones = [
            'pending' => 'bg-neutral-soft',
            'processing' => 'bg-accent-soft',
            'completed' => 'bg-success-soft',
            'failed' => 'bg-danger-soft',
        ];

        foreach (ExtractionStatus::cases() as $status) {
            $this->blade('<x-extraction-status :status="$status" />', ['status' => $status])
                ->assertSee($expectedTones[$status->value], false)
                ->assertSee($status->label())
                ->assertSee('Lecture du texte :');
        }
    }

    public function test_only_the_running_extraction_badge_pulses_and_only_without_reduced_motion(): void
    {
        $this->blade('<x-extraction-status :status="$status" />', ['status' => ExtractionStatus::Processing])
            ->assertSee('motion-safe:animate-pulse', false);

        $this->blade('<x-extraction-status :status="$status" />', ['status' => ExtractionStatus::Completed])
            ->assertDontSee('animate-pulse', false);
    }

    public function test_a_card_with_a_title_is_a_labelled_section(): void
    {
        $this->blade('<x-card title="Informations personnelles" heading-id="profile-title">Contenu</x-card>')
            ->assertSee('<section', false)
            ->assertSee('aria-labelledby="profile-title"', false)
            ->assertSeeInOrder(['<h2', 'id="profile-title"', 'Informations personnelles', '</h2>', 'Contenu'], false);
    }

    public function test_a_danger_card_announces_its_tone(): void
    {
        $this->blade('<x-card tone="danger" title="Supprimer mon compte" heading-id="delete-title">…</x-card>')
            ->assertSee('text-danger', false);
    }

    public function test_an_empty_state_shows_its_title_text_and_actions(): void
    {
        $this->blade('<x-empty-state title="Aucun document">Déposez un fichier.<x-slot:actions><a href="/documents">Déposer</a></x-slot:actions></x-empty-state>')
            ->assertSee('Aucun document')
            ->assertSee('Déposez un fichier.')
            ->assertSee('<a href="/documents">Déposer</a>', false);
    }

    public function test_a_confirmation_modal_is_an_accessible_dialog_with_a_focus_trap(): void
    {
        $this->blade(
            '<x-confirm-modal id="delete-document" title="Supprimer ce document ?">'
            .'<x-slot:trigger><button type="button" x-on:click="show()">Supprimer</button></x-slot:trigger>'
            .'<p>Action définitive.</p>'
            .'<x-slot:actions><button type="button" x-on:click="cancel()">Annuler</button></x-slot:actions>'
            .'</x-confirm-modal>'
        )
            ->assertSee('x-data="confirmDialog"', false)
            ->assertSee('role="dialog"', false)
            ->assertSee('aria-modal="true"', false)
            ->assertSee('aria-labelledby="delete-document-title"', false)
            ->assertSee('<h2 id="delete-document-title"', false)
            ->assertSee('x-trap.noscroll="open"', false)
            ->assertDontSee('.inert', false)
            ->assertSee('x-on:keydown.escape="cancel()"', false)
            ->assertSee('x-on:click.self="cancel()"', false)
            ->assertSee('x-cloak', false)
            ->assertSeeInOrder(['Supprimer', 'Supprimer ce document ?', 'Action définitive.', 'Annuler']);
    }

    public function test_a_confirmation_modal_can_use_its_own_alpine_controller(): void
    {
        $this->blade('<x-confirm-modal id="delete-account" title="Supprimer mon compte ?" controller="deleteAccount(true)"><x-slot:trigger></x-slot:trigger>…</x-confirm-modal>')
            ->assertSee('x-data="deleteAccount(true)"', false);
    }

    public function test_an_icon_is_hidden_from_screen_readers_by_default(): void
    {
        $this->blade('<x-icon name="document-text" />')
            ->assertSee('<svg', false)
            ->assertSee('aria-hidden="true"', false)
            ->assertSee('d="'.Icon::DocumentText->paths()[0].'"', false);
    }

    public function test_an_icon_with_a_label_is_announced(): void
    {
        $this->blade('<x-icon name="check-circle" label="Terminé" />')
            ->assertSee('role="img"', false)
            ->assertSee('aria-label="Terminé"', false)
            ->assertDontSee('aria-hidden', false);
    }

    public function test_an_unknown_icon_is_refused(): void
    {
        $this->expectException(ViewException::class);

        $this->blade('<x-icon name="licorne" />');
    }

    public function test_every_icon_has_at_least_one_path(): void
    {
        foreach (Icon::cases() as $icon) {
            $this->assertNotEmpty($icon->paths(), $icon->value);
        }
    }

    public function test_a_page_header_shows_its_title_description_and_actions(): void
    {
        $this->blade('<x-page-header title="Mes documents" description="Vos fichiers."><x-slot:actions><a href="/x">Action</a></x-slot:actions></x-page-header>')
            ->assertSee('<h1', false)
            ->assertSeeInOrder(['Mes documents', 'Vos fichiers.', 'Action']);
    }

    public function test_the_admin_tabs_are_44_pixels_high_below_the_large_breakpoint(): void
    {
        $html = (string) $this->blade('<x-admin-nav current="users" />');

        $this->assertSame(7, substr_count($html, 'min-h-11'));
        $this->assertSame(7, substr_count($html, 'lg:min-h-10'));
    }

    public function test_the_admin_tabs_stay_in_a_grid_until_the_seven_of_them_fit_on_one_line(): void
    {
        $html = (string) $this->blade('<x-admin-nav current="users" />');

        // Sept onglets font environ 745 px : en ligne seulement à partir de xl (1280 px, barre latérale comprise).
        // En dessous, grille à deux colonnes puis à quatre dès sm ; jamais de « sm:flex » qui déborderait de 640 à 1150 px.
        $this->assertStringContainsString('grid-cols-2', $html);
        $this->assertStringContainsString('sm:grid-cols-4', $html);
        $this->assertStringContainsString('xl:flex', $html);
        $this->assertStringNotContainsString('sm:flex', $html);
        $this->assertStringNotContainsString('lg:flex', $html);
    }

    public function test_an_email_address_can_break_only_before_its_dots_and_at_sign(): void
    {
        $this->blade('<x-email-address address="recette.admin@example.com" />')
            ->assertSee('recette<wbr>.admin<wbr>@example<wbr>.com', false)
            ->assertSee('break-words', false);
    }

    public function test_an_email_address_is_escaped(): void
    {
        $this->blade('<x-email-address address="a<b>@example.com" />')
            ->assertSee('a&lt;b&gt;<wbr>@example<wbr>.com', false);
    }

    public function test_a_button_carries_a_spinner_shown_while_its_livewire_request_runs(): void
    {
        $this->blade('<x-button wire:click="save">Enregistrer</x-button>')
            ->assertSee('<span class="button-spinner" aria-hidden="true"></span>', false);

        $this->assertStringContainsString('[data-loading] > .button-spinner', (string) file_get_contents(resource_path('css/app.css')));
        $this->assertStringContainsString('form[data-loading] button[type=\'submit\'] > .button-spinner', (string) file_get_contents(resource_path('css/app.css')));
    }

    public function test_a_link_button_has_no_spinner(): void
    {
        $this->blade('<x-button href="/documents">Documents</x-button>')
            ->assertDontSee('button-spinner', false);
    }

    public function test_the_skip_link_is_44_pixels_high(): void
    {
        $this->blade('<x-skip-link />')
            ->assertSee('inline-flex min-h-11 items-center', false);
    }
}
