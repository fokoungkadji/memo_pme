<?php

namespace Tests\Unit\TextExtraction;

use App\Services\TextExtraction\PdfPageTextBuilder;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Smalot\PdfParser\Page;

class PdfPageTextBuilderTest extends TestCase
{
    public function test_fragments_far_apart_on_one_line_become_cells(): void
    {
        $page = $this->page('Région Chiffre', [
            [[1, 0, 0, 1, 50.0, 700.0], 'Région'],
            [[1, 0, 0, 1, 180.0, 700.0], 'Chiffre'],
            [[1, 0, 0, 1, 50.0, 680.0], 'Bretagne'],
            [[1, 0, 0, 1, 180.0, 680.0], '830'],
        ]);

        $this->assertSame("Région | Chiffre\nBretagne | 830", (new PdfPageTextBuilder)->build($page));
    }

    public function test_a_cell_ending_or_starting_with_punctuation_is_not_glued_to_its_neighbour(): void
    {
        $page = $this->page('Nord/ Sud 12 % 3', [
            [[1, 0, 0, 1, 50.0, 700.0], 'Nord/'],
            [[1, 0, 0, 1, 150.0, 700.0], 'Sud'],
            [[1, 0, 0, 1, 50.0, 680.0], '12'],
            [[1, 0, 0, 1, 150.0, 680.0], '% 3'],
        ]);

        $this->assertSame("Nord/ | Sud\n12 | % 3", (new PdfPageTextBuilder)->build($page));
    }

    public function test_runs_of_one_sentence_are_not_separated(): void
    {
        $page = $this->page('Un mot en gras, fini', [
            [[1, 0, 0, 1, 50.0, 700.0], 'Un mot en '],
            [[1, 0, 0, 1, 100.0, 700.0], 'gras'],
            [[1, 0, 0, 1, 122.0, 700.0], ', fini'],
        ]);

        $this->assertSame('Un mot en gras, fini', (new PdfPageTextBuilder)->build($page));
    }

    public function test_a_closing_punctuation_after_a_wide_bold_run_is_glued(): void
    {
        $page = $this->page('Le mot de passe contient au moins 14 caractères.', [
            [[1, 0, 0, 1, 72.69, 582.27], 'Le mot de passe contient au moins '],
            [[1, 0, 0, 1, 242.78, 582.27], '14 caractères'],
            [[1, 0, 0, 1, 315.85, 582.27], '.'],
        ]);

        $this->assertSame('Le mot de passe contient au moins 14 caractères.', (new PdfPageTextBuilder)->build($page));
    }

    public function test_cells_wrapped_on_several_lines_stay_in_their_row(): void
    {
        $page = $this->page('Désignation Quantité Prix unitaire HT Total HT Chêne massif qualité choix 1 2,4 1 850,00 € 4 440,00 € Hêtre 0,8 1 120,00 € 896,00 €', [
            [[1, 0, 0, 1, 62.3, 647.2], 'Désignation'],
            [[1, 0, 0, 1, 293.3, 647.2], 'Quantité'],
            [[1, 0, 0, 1, 390.0, 647.2], 'Prix unitaire'],
            [[1, 0, 0, 1, 390.0, 629.6], 'HT'],
            [[1, 0, 0, 1, 482.6, 647.2], 'Total HT'],
            [[1, 0, 0, 1, 62.3, 605.4], 'Chêne massif, qualité choix'],
            [[1, 0, 0, 1, 62.3, 587.7], '1'],
            [[1, 0, 0, 1, 293.3, 605.4], '2,4'],
            [[1, 0, 0, 1, 390.0, 605.4], '1 850,00 €'],
            [[1, 0, 0, 1, 482.6, 605.4], '4 440,00'],
            [[1, 0, 0, 1, 482.6, 587.7], '€'],
            [[1, 0, 0, 1, 62.3, 563.5], 'Hêtre'],
            [[1, 0, 0, 1, 293.3, 563.5], '0,8'],
            [[1, 0, 0, 1, 390.0, 563.5], '1 120,00 €'],
            [[1, 0, 0, 1, 482.6, 563.5], '896,00 €'],
        ]);

        $this->assertSame(
            "Désignation | Quantité | Prix unitaire HT | Total HT\n"
            ."Chêne massif, qualité choix 1 | 2,4 | 1 850,00 € | 4 440,00 €\n"
            .'Hêtre | 0,8 | 1 120,00 € | 896,00 €',
            (new PdfPageTextBuilder)->build($page),
        );
    }

    public function test_a_code_cut_after_a_hyphen_is_joined_back(): void
    {
        $page = $this->page('Référence Désignation PO-BAR- 160 Poignée barre', [
            [[1, 0, 0, 1, 62.3, 647.2], 'Référence'],
            [[1, 0, 0, 1, 130.6, 647.2], 'Désignation'],
            [[1, 0, 0, 1, 62.3, 563.5], 'PO-BAR-'],
            [[1, 0, 0, 1, 62.3, 545.8], '160'],
            [[1, 0, 0, 1, 130.6, 563.5], 'Poignée barre'],
        ]);

        $this->assertSame("Référence | Désignation\nPO-BAR-160 | Poignée barre", (new PdfPageTextBuilder)->build($page));
    }

    public function test_a_cell_filling_its_column_is_still_separated_from_the_next_column(): void
    {
        $page = $this->page('Désignation Quantité Unité Prix Transport 1 forfait 180,00 €', [
            [[1, 0, 0, 1, 62.3, 647.2], 'Désignation'],
            [[1, 0, 0, 1, 293.3, 647.2], 'Quantité'],
            [[1, 0, 0, 1, 350.7, 647.2], 'Unité'],
            [[1, 0, 0, 1, 390.0, 647.2], 'Prix'],
            [[1, 0, 0, 1, 62.3, 466.5], 'Transport'],
            [[1, 0, 0, 1, 293.3, 466.5], '1'],
            [[1, 0, 0, 1, 350.7, 466.5], 'forfait'],
            [[1, 0, 0, 1, 390.0, 466.5], '180,00 €'],
        ]);

        $this->assertSame("Désignation | Quantité | Unité | Prix\nTransport | 1 | forfait | 180,00 €", (new PdfPageTextBuilder)->build($page));
    }

    public function test_a_paragraph_after_a_table_does_not_reuse_its_columns(): void
    {
        $page = $this->page('Référence Désignation PO-160 Poignée barre PO-320 Poignée longue Les commandes passées avant le 15 du mois sont livrées sous huit jours.', [
            [[1, 0, 0, 1, 62.3, 647.2], 'Référence'],
            [[1, 0, 0, 1, 293.3, 647.2], 'Désignation'],
            [[1, 0, 0, 1, 62.3, 623.0], 'PO-160'],
            [[1, 0, 0, 1, 293.3, 623.0], 'Poignée barre'],
            [[1, 0, 0, 1, 62.3, 598.8], 'PO-320'],
            [[1, 0, 0, 1, 293.3, 598.8], 'Poignée longue'],
            [[1, 0, 0, 1, 62.3, 540.0], 'Les commandes passées avant le 15 du mois sont'],
            [[1, 0, 0, 1, 295.3, 540.0], 'livrées sous huit jours.'],
        ]);

        $this->assertSame(
            "Référence | Désignation\nPO-160 | Poignée barre\nPO-320 | Poignée longue\n"
            .'Les commandes passées avant le 15 du mois sont livrées sous huit jours.',
            (new PdfPageTextBuilder)->build($page),
        );
    }

    public function test_a_cell_filling_its_column_after_a_taller_row_is_still_separated(): void
    {
        $page = $this->page('Désignation Unité Prix Chêne massif qualité choix m3 1 850,00 € Transport forfait 180,00 €', [
            [[1, 0, 0, 1, 62.3, 647.2], 'Désignation'],
            [[1, 0, 0, 1, 350.7, 647.2], 'Unité'],
            [[1, 0, 0, 1, 390.0, 647.2], 'Prix'],
            [[1, 0, 0, 1, 62.3, 623.0], 'Chêne massif, qualité'],
            [[1, 0, 0, 1, 62.3, 605.4], 'choix'],
            [[1, 0, 0, 1, 350.7, 623.0], 'm3'],
            [[1, 0, 0, 1, 390.0, 623.0], '1 850,00 €'],
            [[1, 0, 0, 1, 62.3, 581.2], 'Transport, livraison à l’atelier, forfait'],
            [[1, 0, 0, 1, 351.2, 581.2], 'forfait'],
            [[1, 0, 0, 1, 390.0, 581.2], '180,00 €'],
        ]);

        $this->assertSame(
            "Désignation | Unité | Prix\nChêne massif, qualité choix | m3 | 1 850,00 €\n"
            .'Transport, livraison à l’atelier, forfait | forfait | 180,00 €',
            (new PdfPageTextBuilder)->build($page),
        );
    }

    public function test_lines_of_a_paragraph_are_not_taken_for_a_wrapped_cell(): void
    {
        $page = $this->page('Paiement à 45 jours fin de mois, par virement. Indemnité de 40 €. Toute réclamation par lettre recommandée.', [
            [[1, 0, 0, 1, 56.7, 353.9], 'Paiement à '],
            [[1, 0, 0, 1, 113.4, 353.9], '45 jours fin de mois'],
            [[1, 0, 0, 1, 219.5, 353.9], ', par virement.'],
            [[1, 0, 0, 1, 56.7, 336.3], 'Indemnité de 40 €.'],
            [[1, 0, 0, 1, 56.7, 312.7], 'Toute réclamation par lettre'],
            [[1, 0, 0, 1, 56.7, 295.0], 'recommandée.'],
        ]);

        $this->assertSame(
            "Paiement à 45 jours fin de mois, par virement.\nIndemnité de 40 €.\nToute réclamation par lettre\nrecommandée.",
            (new PdfPageTextBuilder)->build($page),
        );
    }

    public function test_a_fragment_going_back_to_the_left_starts_a_new_line(): void
    {
        $page = $this->page('Colonne un Colonne deux', [
            [[1, 0, 0, 1, 300.0, 700.0], 'Colonne deux'],
            [[1, 0, 0, 1, 50.0, 700.0], 'Colonne un'],
        ]);

        $this->assertSame("Colonne deux\nColonne un", (new PdfPageTextBuilder)->build($page));
    }

    public function test_it_falls_back_to_the_plain_text_when_positions_cannot_be_read(): void
    {
        $page = $this->createStub(Page::class);
        $page->method('getText')->willReturn('Texte simple de la page');
        $page->method('getDataTm')->willThrowException(new RuntimeException('illisible'));

        $this->assertSame('Texte simple de la page', (new PdfPageTextBuilder)->build($page));
    }

    public function test_it_falls_back_to_the_plain_text_when_positions_lose_text(): void
    {
        $page = $this->page('Un long texte complet avec beaucoup de mots', [
            [[1, 0, 0, 1, 50.0, 700.0], 'Un long'],
        ]);

        $this->assertSame('Un long texte complet avec beaucoup de mots', (new PdfPageTextBuilder)->build($page));
    }

    /**
     * @param  list<array{0: list<float|int>, 1: string}>  $dataTm
     */
    private function page(string $plainText, array $dataTm): Page
    {
        $page = $this->createStub(Page::class);
        $page->method('getText')->willReturn($plainText);
        $page->method('getDataTm')->willReturn($dataTm);

        return $page;
    }
}
