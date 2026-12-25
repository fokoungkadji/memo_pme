<?php

namespace Tests\Unit;

use App\Support\DocumentDateDetector;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Date d'un document trouvée au début de son texte (tâche 20.3) : elle permet au modèle de
 * privilégier l'information la plus récente quand deux documents se contredisent.
 */
class DocumentDateDetectorTest extends TestCase
{
    /**
     * @return array<string, array{string, string|null}>
     */
    public static function texts(): array
    {
        return [
            'lieu, le …' => ["Note de service n° 2026-03\n\nValmorin, le 9 mars 2026.\n\nObjet : plafonds", '2026-03-09'],
            'version du …, puis date d\'application' => ['Version 2.0 du 15 septembre 2025, applicable à partir du 1er octobre 2025.', '2025-09-15'],
            'date d\'application seule ignorée, date suivante gardée' => ['Applicable à partir du 1er octobre 2025. Fait le 3 juin 2024.', '2024-06-03'],
            'échéance ignorée' => ['Contrat valable jusqu\'au 30 juin 2027.', null],
            'à compter du ignoré' => ['À compter du 1er janvier 2026, les tarifs changent.', null],
            'étiquette Date :' => ["Devis n° 118\nDate : 16 février 2026\nClient : Boisenval", '2026-02-16'],
            'majuscules' => ['COMPTE RENDU DE LA RÉUNION DU 5 MARS 2026', '2026-03-05'],
            '1er en début de ligne' => ["Le 1er avril 2026\n\nMadame,", '2026-04-01'],
            'jj/mm/aaaa' => ['Facture n° 12 du 12/03/2026', '2026-03-12'],
            'jj.mm.aaaa' => ['Émise le 04.11.2025 à Valmorin', '2025-11-04'],
            'aaaa-mm-jj' => ['Export du 2026-01-19', '2026-01-19'],
            'mois sans accent' => ['Valmorin, le 2 fevrier 2026', '2026-02-02'],
            'août' => ['Mis à jour le 25 août 2025', '2025-08-25'],
            'date étiquetée préférée à une date nue plus haut' => ["Réunion prévue 12 mars 2026.\nDate : 2 février 2026", '2026-02-02'],
            'date nue gardée sans date étiquetée' => ['Bilan 2025 : réunion 20 novembre 2025, atelier.', '2025-11-20'],
            'date impossible' => ['Valmorin, le 31 février 2026', null],
            'année trop ancienne' => ['Fondée le 3 mai 1985', null],
            'trop loin dans le futur' => ['Valmorin, le 3 mai 2029', null],
            'aucune date' => ['Règlement intérieur de l\'atelier.', null],
            'texte vide' => ['', null],
            'nombre qui ressemble à une date' => ['Référence 12/34/5678 et lot 2026-13-45', null],
        ];
    }

    #[DataProvider('texts')]
    public function test_the_date_of_the_document_is_found_at_the_start_of_its_text(string $text, ?string $expected): void
    {
        $date = (new DocumentDateDetector)->detect($text, CarbonImmutable::parse('2026-12-25'));

        $this->assertSame($expected, $date?->toDateString());
    }

    public function test_a_date_far_from_the_start_of_the_text_is_ignored(): void
    {
        $text = str_repeat('Texte sans date. ', 100).'Valmorin, le 9 mars 2026.';

        $this->assertNull((new DocumentDateDetector)->detect($text, CarbonImmutable::parse('2026-12-25')));
    }

    public function test_up_to_one_year_after_today_is_accepted(): void
    {
        $date = (new DocumentDateDetector)->detect('Valmorin, le 20 décembre 2027', CarbonImmutable::parse('2026-12-25'));

        $this->assertSame('2027-12-20', $date?->toDateString());
    }

    public function test_the_found_date_has_no_time(): void
    {
        $date = (new DocumentDateDetector)->detect('Valmorin, le 9 mars 2026', CarbonImmutable::parse('2026-12-25 15:42:00'));

        $this->assertSame('2026-03-09 00:00:00', $date?->format('Y-m-d H:i:s'));
    }
}
