<?php

namespace Tests\Unit\Rag;

use App\Ai\Data\DocumentChunk;
use App\Services\Rag\TextChunker;
use PHPUnit\Framework\TestCase;

class TextChunkerTest extends TestCase
{
    private function chunker(int $target = 100, int $max = 200, int $overlap = 20): TextChunker
    {
        return new TextChunker($target, $max, $overlap);
    }

    /**
     * @param  list<DocumentChunk>  $chunks
     * @return list<string>
     */
    private function contents(array $chunks): array
    {
        return array_map(static fn (DocumentChunk $chunk): string => $chunk->content, $chunks);
    }

    /**
     * @param  list<DocumentChunk>  $chunks
     */
    private function assertPositionsMatch(string $text, array $chunks): void
    {
        foreach ($chunks as $position => $chunk) {
            $this->assertSame($position, $chunk->index);
            $this->assertSame($chunk->content, mb_substr($text, $chunk->start, $chunk->end - $chunk->start));
            $this->assertSame($chunk->end - $chunk->start, mb_strlen($chunk->content));
        }
    }

    public function test_an_empty_text_gives_no_chunk(): void
    {
        $this->assertSame([], $this->chunker()->chunk(''));
        $this->assertSame([], $this->chunker()->chunk(" \n\n\t "));
    }

    public function test_a_text_shorter_than_a_chunk_gives_one_chunk(): void
    {
        $chunks = $this->chunker()->chunk('Une seule phrase.');

        $this->assertCount(1, $chunks);
        $this->assertSame(0, $chunks[0]->index);
        $this->assertSame('Une seule phrase.', $chunks[0]->content);
        $this->assertSame(0, $chunks[0]->start);
        $this->assertSame(17, $chunks[0]->end);
        $this->assertNull($chunks[0]->section);
        $this->assertNull($chunks[0]->tableHeader);
    }

    public function test_surrounding_blank_space_is_not_part_of_a_chunk(): void
    {
        $chunks = $this->chunker()->chunk("\n\n  Bonjour.  \n\n");

        $this->assertSame(['Bonjour.'], $this->contents($chunks));
        $this->assertSame(4, $chunks[0]->start);
        $this->assertSame(12, $chunks[0]->end);
    }

    public function test_it_prefers_cutting_between_paragraphs(): void
    {
        $paragraphs = [
            'Premier paragraphe assez court pour tenir avec le suivant.',
            'Deuxième paragraphe, lui aussi de taille moyenne pour le test.',
            'Troisième paragraphe qui doit commencer un nouveau morceau.',
        ];
        $text = implode("\n\n", $paragraphs);

        $chunks = $this->chunker(130, 260, 0)->chunk($text);

        $this->assertSame([$paragraphs[0]."\n\n".$paragraphs[1], $paragraphs[2]], $this->contents($chunks));
    }

    public function test_it_cuts_between_sentences_in_a_long_paragraph(): void
    {
        $text = str_repeat('Voici une phrase de taille normale pour le test. ', 12);

        $chunks = $this->chunker(120, 240, 0)->chunk($text);

        $this->assertGreaterThan(3, count($chunks));
        foreach ($chunks as $chunk) {
            $this->assertStringEndsWith('.', $chunk->content);
            $this->assertStringStartsWith('Voici', $chunk->content);
            $this->assertLessThanOrEqual(240, mb_strlen($chunk->content));
        }
    }

    public function test_it_cuts_between_words_when_a_sentence_is_too_long(): void
    {
        $words = array_map(static fn (int $n): string => 'mot'.$n, range(1, 120));
        $text = implode(' ', $words);

        $chunks = $this->chunker(100, 200, 0)->chunk($text);

        $this->assertGreaterThan(5, count($chunks));
        $found = [];
        foreach ($chunks as $chunk) {
            $this->assertLessThanOrEqual(200, mb_strlen($chunk->content));
            array_push($found, ...explode(' ', $chunk->content));
        }
        $this->assertSame($words, $found);
    }

    public function test_abbreviations_and_numbers_are_not_cut(): void
    {
        $text = 'M. Dupont a signé le contrat, art. 12, pour 1 250,00 € HT à raison de 1,5 % par mois. '
            .'Mme Martin a validé le 12/03/2026 le devis n° 5 de la S.A. Durand, soit 3 janv. 2026 pour finir.';

        $chunks = $this->chunker(60, 120, 0)->chunk($text);

        foreach ($chunks as $chunk) {
            $this->assertDoesNotMatchRegularExpression('/(?:\bM\.|\bMme|art\.|n°|\bS\.A\.|janv\.|1|1 250,|12)$/u', $chunk->content);
        }
        $this->assertSame(
            ['M. Dupont a signé le contrat, art. 12, pour 1 250,00 € HT à raison de 1,5 % par mois.'],
            [$chunks[0]->content],
        );
    }

    public function test_table_rows_stay_whole_and_the_header_row_follows_the_cut(): void
    {
        $rows = ['Désignation | Quantité | Prix'];
        foreach (range(1, 12) as $n) {
            $rows[] = "Article numéro $n | $n | {$n}0,00 €";
        }
        $text = "Devis pour le client.\n\n".implode("\n", $rows);

        $chunks = $this->chunker(150, 300, 20)->chunk($text);

        $this->assertGreaterThan(1, count($chunks));
        $this->assertNull($chunks[0]->tableHeader);
        $this->assertStringContainsString($rows[0], $chunks[0]->content);
        foreach (array_slice($chunks, 1) as $chunk) {
            $this->assertSame($rows[0], $chunk->tableHeader);
            $this->assertStringNotContainsString($rows[0], $chunk->content);
        }
        foreach ($chunks as $chunk) {
            foreach (explode("\n", $chunk->content) as $line) {
                if (str_contains($line, ' | ')) {
                    $this->assertContains($line, $rows);
                }
            }
        }
        $this->assertPositionsMatch($text, $chunks);
    }

    public function test_a_table_cut_in_two_chunks_keeps_its_header_for_the_second_one(): void
    {
        $text = "Nom | Ville | Montant\n"
            ."Alice Martin | Lyon | 1 200,00 €\n"
            ."Bernard Petit | Paris | 3 400,00 €\n"
            ."Chloé Durand | Lille | 5 600,00 €\n"
            .'David Moreau | Nantes | 7 800,00 €';

        $chunks = $this->chunker(90, 180, 0)->chunk($text);

        $this->assertCount(2, $chunks);
        $this->assertNull($chunks[0]->tableHeader);
        $this->assertSame('Nom | Ville | Montant', $chunks[1]->tableHeader);
        $this->assertStringStartsNotWith('Nom', $chunks[1]->content);
        $this->assertStringNotContainsString('Nom | Ville', $chunks[1]->content);
        $this->assertSame($chunks[1]->content, mb_substr($text, $chunks[1]->start, $chunks[1]->end - $chunks[1]->start));
    }

    public function test_a_table_row_longer_than_the_maximum_is_cut_between_cells(): void
    {
        $cells = array_map(static fn (int $n): string => str_repeat(chr(96 + $n), 70), range(1, 6));
        $text = 'Ligne | Titre'."\n".implode(' | ', $cells);

        $chunks = $this->chunker(100, 200, 0)->chunk($text);

        $found = [];
        foreach ($chunks as $chunk) {
            $this->assertLessThanOrEqual(200, mb_strlen($chunk->content));
            foreach (explode("\n", $chunk->content) as $line) {
                foreach (explode(' | ', $line) as $cell) {
                    $found[] = $cell;
                }
            }
        }
        foreach ($cells as $cell) {
            $this->assertContains($cell, $found);
        }
        $this->assertSame('Ligne | Titre', $chunks[1]->tableHeader);
    }

    public function test_bullet_items_stay_whole_when_they_fit(): void
    {
        $items = [];
        foreach (range(1, 10) as $n) {
            $items[] = "• Élément numéro $n de la liste. Il contient deux phrases courtes.";
        }
        $text = "Liste des points :\n".implode("\n", $items);

        $chunks = $this->chunker(150, 300, 0)->chunk($text);

        $this->assertGreaterThan(2, count($chunks));
        foreach ($chunks as $chunk) {
            foreach (explode("\n", $chunk->content) as $line) {
                $this->assertTrue($line === 'Liste des points :' || in_array($line, $items, true), $line);
            }
        }
    }

    public function test_a_bullet_item_longer_than_the_maximum_is_cut_between_sentences(): void
    {
        $item = '- '.str_repeat('Une phrase de remplissage assez longue. ', 12);
        $chunks = $this->chunker(100, 200, 0)->chunk(trim($item));

        $this->assertGreaterThan(2, count($chunks));
        foreach ($chunks as $chunk) {
            $this->assertLessThanOrEqual(200, mb_strlen($chunk->content));
            $this->assertStringEndsWith('.', $chunk->content);
        }
    }

    public function test_a_word_longer_than_the_maximum_is_cut_in_slices(): void
    {
        $url = 'https://exemple.fr/'.str_repeat('abcdef/', 80);
        $text = "Voir $url pour le détail.";

        $chunks = $this->chunker(100, 200, 20)->chunk($text);

        foreach ($chunks as $chunk) {
            $this->assertLessThanOrEqual(200, mb_strlen($chunk->content));
        }
        $this->assertStringContainsString('Voir', $chunks[0]->content);
        $this->assertStringEndsWith('pour le détail.', $chunks[array_key_last($chunks)]->content);
        $this->assertPositionsMatch($text, $chunks);
    }

    public function test_positions_count_characters_not_bytes(): void
    {
        $text = 'Éléphant « café » 😀 日本語. Deuxième phrase avec 😀😀 emojis et accents é à ü. '
            .str_repeat('Encore une phrase avec des accents : été, forêt, garçon. ', 6);

        $chunks = $this->chunker(80, 160, 15)->chunk($text);

        $this->assertGreaterThan(2, count($chunks));
        $this->assertPositionsMatch($text, $chunks);
        $this->assertSame(0, $chunks[0]->start);
        $this->assertSame(mb_strlen(rtrim($text)), $chunks[array_key_last($chunks)]->end);
    }

    public function test_windows_line_breaks_keep_exact_positions(): void
    {
        $text = "Titre du document\r\n\r\nPremier paragraphe de texte.\r\nSuite du paragraphe. Autre phrase ici.\r\n\r\n"
            .str_repeat("Une ligne de plus dans le texte.\r\n", 8);

        $chunks = $this->chunker(90, 180, 15)->chunk($text);

        $this->assertGreaterThan(1, count($chunks));
        $this->assertPositionsMatch($text, $chunks);
        foreach ($chunks as $chunk) {
            $this->assertStringStartsNotWith("\r", $chunk->content);
            $this->assertStringEndsNotWith("\r", $chunk->content);
        }
    }

    public function test_neighbouring_chunks_overlap_by_whole_sentences_within_the_setting(): void
    {
        $text = str_repeat('Phrase courte numéro un. Autre phrase numéro deux. ', 14);

        $chunks = $this->chunker(120, 240, 40)->chunk($text);

        $this->assertGreaterThan(3, count($chunks));
        for ($i = 1; $i < count($chunks); $i++) {
            $shared = $chunks[$i - 1]->end - $chunks[$i]->start;
            $this->assertGreaterThan(0, $shared, "Morceau $i sans chevauchement");
            $this->assertLessThanOrEqual(40, $shared);
        }
        $this->assertPositionsMatch($text, $chunks);
    }

    public function test_no_overlap_when_it_is_set_to_zero(): void
    {
        $text = str_repeat('Phrase courte numéro un. Autre phrase numéro deux. ', 14);

        $chunks = $this->chunker(120, 240, 0)->chunk($text);

        for ($i = 1; $i < count($chunks); $i++) {
            $this->assertGreaterThanOrEqual($chunks[$i - 1]->end, $chunks[$i]->start);
        }
    }

    public function test_table_rows_are_never_repeated_by_the_overlap(): void
    {
        $rows = array_map(static fn (int $n): string => "Ligne $n | valeur $n | 10,00 €", range(1, 30));

        $chunks = $this->chunker(100, 200, 60)->chunk(implode("\n", $rows));

        for ($i = 1; $i < count($chunks); $i++) {
            $this->assertGreaterThanOrEqual($chunks[$i - 1]->end, $chunks[$i]->start);
        }
    }

    public function test_the_section_is_a_metadata_and_the_content_is_untouched(): void
    {
        $text = "1. Conditions générales\n\n"
            .str_repeat("Le client s'engage à payer les factures dans les délais prévus. ", 5)
            ."\n\nARTICLE 2\n\n"
            .str_repeat("Le prestataire s'engage à livrer le travail demandé. ", 5)
            ."\n\nModalités :\n\n".str_repeat('Paiement par virement uniquement, sous trente jours. ', 6);

        $chunks = $this->chunker(150, 300, 0)->chunk($text);

        $this->assertSame('1. Conditions générales', $chunks[0]->section);
        $this->assertStringStartsWith('1. Conditions générales', $chunks[0]->content);
        $sections = array_values(array_unique(array_map(static fn (DocumentChunk $chunk): ?string => $chunk->section, $chunks)));
        $this->assertSame(['1. Conditions générales', 'ARTICLE 2', 'Modalités :'], $sections);
        $this->assertPositionsMatch($text, $chunks);
    }

    public function test_numbered_titles_inside_a_paragraph_are_recognised(): void
    {
        $text = "Charte informatique\nDocument fictif. Version du 6 octobre 2025.\n"
            ."1. Champ d'application\nCette charte s'applique à tous les utilisateurs des ordinateurs.\n"
            ."2. Mots de passe et accès\nLe mot de passe contient au moins 14 caractères.\n"
            ."Article 3. Durée du contrat\nLe contrat dure trois ans à partir de sa signature.";

        $chunks = $this->chunker(60, 120, 0)->chunk($text);

        $this->assertSame("1. Champ d'application", $this->chunkContaining($chunks, 'Cette charte')->section);
        $this->assertSame('2. Mots de passe et accès', $this->chunkContaining($chunks, 'Le mot de passe')->section);
        $this->assertSame('Article 3. Durée du contrat', $this->chunkContaining($chunks, 'Le contrat dure')->section);
        $this->assertNull($this->chunkContaining($chunks, 'Document fictif')->section);
        $this->assertPositionsMatch($text, $chunks);
    }

    public function test_a_numbered_title_after_a_table_row_is_recognised(): void
    {
        $text = "Catégorie | Durée\nCadres | 4 mois\nArticle 3. Rémunération\nLe salaire est versé chaque mois.";

        $chunks = $this->chunker(40, 80, 0)->chunk($text);

        $this->assertSame('Article 3. Rémunération', $this->chunkContaining($chunks, 'Le salaire')->section);
    }

    public function test_a_numbered_list_inside_a_paragraph_is_not_taken_for_titles(): void
    {
        $text = "Pour commander, suivez ces étapes.\n1. Choisir le modèle\n2. Remplir le bon\n3. Envoyer le bon\nLa commande part ensuite.";

        $chunks = $this->chunker(40, 80, 0)->chunk($text);

        foreach ($chunks as $chunk) {
            $this->assertNull($chunk->section);
        }
    }

    public function test_a_line_starting_with_a_number_in_the_middle_of_a_sentence_is_not_a_title(): void
    {
        $text = "Le délai de préavis est fixé à\n3. Mois pleins comptés depuis la réception de la lettre.";

        $chunks = $this->chunker(40, 80, 0)->chunk($text);

        foreach ($chunks as $chunk) {
            $this->assertNull($chunk->section);
        }
    }

    public function test_an_initial_or_a_year_at_the_start_of_a_line_is_not_a_title(): void
    {
        $text = "Le contrat a été signé le 3 mars.\nC. Martin a représenté la société\nauprès du client.\n"
            ."La première commande date de\n2024. Les suivantes ont été passées\nchaque trimestre.\n"
            ."Le bon a été visé.\nL. Durand en garde une copie signée\ndans le dossier.";

        $chunks = $this->chunker(40, 80, 0)->chunk($text);

        foreach ($chunks as $chunk) {
            $this->assertNull($chunk->section, $chunk->content);
        }
    }

    public function test_roman_numbered_titles_inside_a_paragraph_are_recognised(): void
    {
        $text = "Présentation de l'atelier.\nI. Organisation\nL'atelier compte six postes.\nII. Sécurité\nLe port des lunettes est obligatoire.";

        $chunks = $this->chunker(30, 60, 0)->chunk($text);

        $this->assertSame('I. Organisation', $this->chunkContaining($chunks, 'six postes')->section);
        $this->assertSame('II. Sécurité', $this->chunkContaining($chunks, 'lunettes')->section);
    }

    public function test_an_article_number_never_ends_a_chunk(): void
    {
        $text = str_repeat("Le salarié respecte les consignes de l'atelier. ", 4)
            ."\nArticle 6. Rupture du contrat\nChaque partie peut mettre fin au contrat en respectant le préavis prévu.";

        foreach ([60, 80, 100, 120] as $target) {
            $chunks = $this->chunker($target, $target * 2, 0)->chunk($text);

            foreach ($chunks as $chunk) {
                $this->assertDoesNotMatchRegularExpression('/Article \d+\.$/u', $chunk->content);
            }
        }
    }

    /**
     * @param  list<DocumentChunk>  $chunks
     */
    private function chunkContaining(array $chunks, string $needle): DocumentChunk
    {
        foreach ($chunks as $chunk) {
            if (str_contains($chunk->content, $needle)) {
                return $chunk;
            }
        }

        $this->fail("Aucun morceau ne contient {$needle}.");
    }

    public function test_an_ordinary_short_sentence_is_not_a_title(): void
    {
        $chunks = $this->chunker()->chunk("Bonjour tout le monde\n\nVoici la suite du texte.");

        $this->assertNull($chunks[0]->section);
    }

    public function test_a_title_is_never_left_alone_at_the_end_of_a_chunk(): void
    {
        $text = str_repeat('Une phrase de remplissage pour le test. ', 3)
            ."\n\nCHAPITRE SUIVANT\n\nLe texte du chapitre suivant commence ici.";

        $chunks = $this->chunker(140, 280, 0)->chunk($text);

        foreach ($chunks as $position => $chunk) {
            if ($position < array_key_last($chunks)) {
                $this->assertStringEndsNotWith('CHAPITRE SUIVANT', $chunk->content);
            }
        }
    }

    public function test_the_target_and_overlap_are_corrected_when_incoherent(): void
    {
        $chunker = new TextChunker(100, 50, 500);

        $text = str_repeat('Une phrase de remplissage pour le test. ', 20);
        foreach ($chunker->chunk($text) as $chunk) {
            $this->assertLessThanOrEqual(200, mb_strlen($chunk->content));
        }
        $this->assertSame(200, $chunker->maxCharacters);
        $this->assertLessThan(100, $chunker->overlapCharacters);
    }

    public function test_a_title_longer_than_the_maximum_is_cut_and_the_chunking_ends(): void
    {
        $text = "Intro.\n\nTITRE TRES LONG EN MAJUSCULES POUR LE TEST DE TAILLE DE MORCEAU XXXXX\n\nSuite du texte ici.";

        $chunks = (new TextChunker(30, 60, 5))->chunk($text);

        $this->assertNotEmpty($chunks);
        foreach ($chunks as $chunk) {
            $this->assertLessThanOrEqual(60, mb_strlen($chunk->content));
        }
        $this->assertPositionsMatch($text, $chunks);
        $this->assertStringContainsString('Suite du texte ici.', $chunks[array_key_last($chunks)]->content);
    }

    public function test_tiny_sizes_still_terminate_with_exact_positions(): void
    {
        $text = "Un titre\n\nAlice | Lyon | 12\nBob | Lille | 7\n\n- un élément de liste assez long\n\nFin du texte. 😀😀";

        $chunks = (new TextChunker(1, 2, 0))->chunk($text);

        $this->assertNotEmpty($chunks);
        foreach ($chunks as $chunk) {
            $this->assertLessThanOrEqual(2, mb_strlen($chunk->content));
        }
        $this->assertPositionsMatch($text, $chunks);
    }
}
