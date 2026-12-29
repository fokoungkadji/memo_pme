<?php

namespace Tests\Feature\EInvoice;

use App\Exceptions\IncompleteInvoiceDataException;
use App\Exceptions\InconsistentInvoiceAmountsException;
use App\Services\EInvoice\CiiInvoiceWriter;
use App\Support\InvoiceData;
use DOMDocument;
use DOMXPath;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class CiiInvoiceWriterTest extends TestCase
{
    use SampleInvoiceData;

    private const string SCHEMA = 'xsd/cii-d16b/CrossIndustryInvoice_100pD16B.xsd';

    private const string AGREEMENT = '/rsm:CrossIndustryInvoice/rsm:SupplyChainTradeTransaction/ram:ApplicableHeaderTradeAgreement';

    private const string SETTLEMENT = '/rsm:CrossIndustryInvoice/rsm:SupplyChainTradeTransaction/ram:ApplicableHeaderTradeSettlement';

    private const string LINE = '/rsm:CrossIndustryInvoice/rsm:SupplyChainTradeTransaction/ram:IncludedSupplyChainTradeLineItem';

    private const string SUMMATION = self::SETTLEMENT.'/ram:SpecifiedTradeSettlementHeaderMonetarySummation';

    private function write(InvoiceData $invoice): string
    {
        return app(CiiInvoiceWriter::class)->write($invoice);
    }

    private function parse(string $xml): DOMXPath
    {
        $document = new DOMDocument;
        $this->assertTrue($document->loadXML($xml, LIBXML_NONET));
        $this->assertNull($document->doctype);

        $xpath = new DOMXPath($document);
        $xpath->registerNamespace('rsm', 'urn:un:unece:uncefact:data:standard:CrossIndustryInvoice:100');
        $xpath->registerNamespace('ram', 'urn:un:unece:uncefact:data:standard:ReusableAggregateBusinessInformationEntity:100');
        $xpath->registerNamespace('udt', 'urn:un:unece:uncefact:data:standard:UnqualifiedDataType:100');

        return $xpath;
    }

    private function assertValidAgainstSchema(string $xml): void
    {
        $document = new DOMDocument;
        $document->loadXML($xml, LIBXML_NONET);

        $previous = libxml_use_internal_errors(true);
        $valid = $document->schemaValidate(resource_path(self::SCHEMA));
        $errors = array_map(fn ($error): string => trim($error->message), libxml_get_errors());
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $this->assertTrue($valid, implode("\n", $errors));
    }

    /**
     * @param  array<string, string>  $expected  chemin XPath => valeur
     */
    private function assertValues(DOMXPath $xpath, array $expected): void
    {
        foreach ($expected as $path => $value) {
            $nodes = $xpath->query($path);
            $this->assertNotFalse($nodes, $path);
            $this->assertSame(1, $nodes->length, $path);
            $this->assertSame($value, $nodes->item(0)?->textContent, $path);
        }
    }

    private function assertAbsent(DOMXPath $xpath, string ...$paths): void
    {
        foreach ($paths as $path) {
            $this->assertSame(0, $xpath->query($path)?->length, $path);
        }
    }

    public function test_the_schema_check_rejects_elements_out_of_order(): void
    {
        $document = new DOMDocument;
        $xml = str_replace('ram:TypeCode>380', 'ram:ID>380', $this->write($this->privateCustomer()));
        $document->loadXML(str_replace('380</ram:TypeCode>', '380</ram:ID>', $xml), LIBXML_NONET);

        $previous = libxml_use_internal_errors(true);
        $valid = $document->schemaValidate(resource_path(self::SCHEMA));
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $this->assertFalse($valid);
    }

    public function test_every_mandatory_field_is_present_and_valid(): void
    {
        $xml = $this->write($this->privateCustomer());
        $this->assertValidAgainstSchema($xml);

        $seller = self::AGREEMENT.'/ram:SellerTradeParty';
        $buyer = self::AGREEMENT.'/ram:BuyerTradeParty';

        $this->assertValues($this->parse($xml), [
            '//ram:GuidelineSpecifiedDocumentContextParameter/ram:ID' => 'urn:cen.eu:en16931:2017',
            '/rsm:CrossIndustryInvoice/rsm:ExchangedDocument/ram:ID' => 'MEMO-2026-000007',
            '//rsm:ExchangedDocument/ram:TypeCode' => '380',
            '//rsm:ExchangedDocument/ram:IssueDateTime/udt:DateTimeString[@format="102"]' => '20261229',
            '//rsm:ExchangedDocument/ram:IncludedNote/ram:Content' => 'Document de démonstration, paiement simulé, sans valeur comptable',
            self::SETTLEMENT.'/ram:InvoiceCurrencyCode' => 'EUR',
            $seller.'/ram:Name' => 'Mémo_PME Démonstration (société fictive)',
            $seller.'/ram:SpecifiedLegalOrganization/ram:ID[@schemeID="0002"]' => '000000000',
            $seller.'/ram:PostalTradeAddress/ram:PostcodeCode' => '75000',
            $seller.'/ram:PostalTradeAddress/ram:LineOne' => '12 rue de l’Exemple',
            $seller.'/ram:PostalTradeAddress/ram:CityName' => 'Paris',
            $seller.'/ram:PostalTradeAddress/ram:CountryID' => 'FR',
            $seller.'/ram:SpecifiedTaxRegistration/ram:ID[@schemeID="VA"]' => 'FR00000000000',
            $buyer.'/ram:Name' => 'Alice Martin',
            $buyer.'/ram:PostalTradeAddress/ram:PostcodeCode' => '69000',
            $buyer.'/ram:PostalTradeAddress/ram:LineOne' => '3 rue des Essais',
            $buyer.'/ram:PostalTradeAddress/ram:CityName' => 'Lyon',
            $buyer.'/ram:PostalTradeAddress/ram:CountryID' => 'FR',
            self::LINE.'/ram:AssociatedDocumentLineDocument/ram:LineID' => '1',
            self::LINE.'/ram:SpecifiedTradeProduct/ram:Name' => 'Pack de 50 requêtes',
            self::LINE.'/ram:SpecifiedLineTradeAgreement/ram:NetPriceProductTradePrice/ram:ChargeAmount' => '4.08',
            self::LINE.'/ram:SpecifiedLineTradeDelivery/ram:BilledQuantity[@unitCode="C62"]' => '1',
            self::LINE.'//ram:ApplicableTradeTax/ram:TypeCode' => 'VAT',
            self::LINE.'//ram:ApplicableTradeTax/ram:CategoryCode' => 'S',
            self::LINE.'//ram:ApplicableTradeTax/ram:RateApplicablePercent' => '20.00',
            self::LINE.'//ram:SpecifiedTradeSettlementLineMonetarySummation/ram:LineTotalAmount' => '4.08',
            '//ram:ActualDeliverySupplyChainEvent/ram:OccurrenceDateTime/udt:DateTimeString[@format="102"]' => '20261229',
            self::SETTLEMENT.'/ram:SpecifiedTradeSettlementPaymentMeans/ram:TypeCode' => '68',
            self::SETTLEMENT.'/ram:SpecifiedTradeSettlementPaymentMeans/ram:Information' => 'Paiement simulé (démonstration)',
            self::SETTLEMENT.'/ram:ApplicableTradeTax/ram:CalculatedAmount' => '0.82',
            self::SETTLEMENT.'/ram:ApplicableTradeTax/ram:TypeCode' => 'VAT',
            self::SETTLEMENT.'/ram:ApplicableTradeTax/ram:BasisAmount' => '4.08',
            self::SETTLEMENT.'/ram:ApplicableTradeTax/ram:CategoryCode' => 'S',
            self::SETTLEMENT.'/ram:ApplicableTradeTax/ram:RateApplicablePercent' => '20.00',
            self::SUMMATION.'/ram:LineTotalAmount' => '4.08',
            self::SUMMATION.'/ram:TaxBasisTotalAmount' => '4.08',
            self::SUMMATION.'/ram:TaxTotalAmount[@currencyID="EUR"]' => '0.82',
            self::SUMMATION.'/ram:GrandTotalAmount' => '4.90',
            self::SUMMATION.'/ram:TotalPrepaidAmount' => '4.90',
            self::SUMMATION.'/ram:DuePayableAmount' => '0.00',
        ]);
    }

    public function test_a_private_customer_has_no_business_identifiers_nor_contact_nor_period(): void
    {
        $xpath = $this->parse($this->write($this->privateCustomer()));
        $buyer = self::AGREEMENT.'/ram:BuyerTradeParty';

        $this->assertAbsent(
            $xpath,
            $buyer.'/ram:SpecifiedLegalOrganization',
            $buyer.'/ram:SpecifiedTaxRegistration',
            $buyer.'/ram:DefinedTradeContact',
            '//ram:BillingSpecifiedPeriod',
        );
    }

    public function test_a_company_customer_has_its_name_contact_identifiers_and_period(): void
    {
        $xml = $this->write($this->companyCustomer());
        $this->assertValidAgainstSchema($xml);
        $buyer = self::AGREEMENT.'/ram:BuyerTradeParty';

        $this->assertValues($this->parse($xml), [
            $buyer.'/ram:Name' => 'Atelier Fictif',
            $buyer.'/ram:DefinedTradeContact/ram:PersonName' => 'Alice Martin',
            $buyer.'/ram:SpecifiedLegalOrganization/ram:ID[@schemeID="0002"]' => '000000018',
            $buyer.'/ram:SpecifiedTaxRegistration/ram:ID[@schemeID="VA"]' => 'FR66000000018',
            '//ram:BillingSpecifiedPeriod/ram:StartDateTime/udt:DateTimeString' => '20261229',
            '//ram:BillingSpecifiedPeriod/ram:EndDateTime/udt:DateTimeString' => '20270129',
        ]);
    }

    public function test_dates_are_the_day_in_the_display_timezone(): void
    {
        $xpath = $this->parse($this->write($this->privateCustomer(['issued_at' => '2026-12-31T23:30:00+00:00'])));

        $this->assertValues($xpath, ['//rsm:ExchangedDocument/ram:IssueDateTime/udt:DateTimeString' => '20270101']);
    }

    public function test_an_invoice_without_the_optional_data_is_still_valid(): void
    {
        $stored = $this->privateCustomer()->toArray();
        unset($stored['note'], $stored['payment_means_code'], $stored['period']);

        $xml = $this->write(InvoiceData::fromArray($stored));

        $this->assertValidAgainstSchema($xml);
        $this->assertAbsent($this->parse($xml), '//ram:IncludedNote', '//ram:SpecifiedTradeSettlementPaymentMeans');
    }

    /**
     * Un renouvellement d'un abonné sans adresse : aucun XML, et aucun pays inventé.
     */
    public function test_a_buyer_without_address_gets_no_xml(): void
    {
        $stored = $this->privateCustomer()->toArray();
        unset($stored['customer']['address']);
        $invoice = InvoiceData::fromArray($stored);

        $this->assertFalse(app(CiiInvoiceWriter::class)->canGenerate($invoice));
        $this->expectException(IncompleteInvoiceDataException::class);
        $this->expectExceptionMessage('BT-55');

        $this->write($invoice);
    }

    /**
     * @return array<string, array{string, array<string, mixed>}>
     */
    public static function missingData(): array
    {
        return [
            'numéro vide' => ['BT-1', ['number' => '']],
            'vendeur sans nom' => ['BT-27', ['seller' => ['name' => ' ']]],
            'vendeur sans SIREN' => ['BT-30', ['seller' => ['siren' => '']]],
            'vendeur sans n° de TVA' => ['BT-31', ['seller' => ['vat_number' => '']]],
            'vendeur sans pays' => ['BT-40', ['seller' => ['address' => ['country' => '']]]],
            'nom acheteur fait de caractères de contrôle' => ['BT-44', ['customer' => ['name' => "\u{0007}\u{200D}"]]],
            'acheteur sans pays' => ['BT-55', ['customer' => ['address' => ['country' => '']]]],
            'désignation vide' => ['BT-153', ['line' => ['designation' => '']]],
        ];
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    #[DataProvider('missingData')]
    public function test_a_missing_mandatory_value_is_named(string $term, array $overrides): void
    {
        $this->assertSame([$term], app(CiiInvoiceWriter::class)->missingData($this->privateCustomer($overrides)));
    }

    /**
     * @return array<string, array{int, int, int, string, string, string}>
     */
    public static function catalogPrices(): array
    {
        return [
            'pack 50' => [408, 82, 490, '4.08', '0.82', '4.90'],
            'pack 200' => [1242, 248, 1490, '12.42', '2.48', '14.90'],
            'pack 500' => [2492, 498, 2990, '24.92', '4.98', '29.90'],
            'abonnement' => [825, 165, 990, '8.25', '1.65', '9.90'],
            'moins d’un euro' => [5, 1, 6, '0.05', '0.01', '0.06'],
        ];
    }

    #[DataProvider('catalogPrices')]
    public function test_the_totals_are_exact_to_the_cent(int $net, int $vat, int $gross, string $netText, string $vatText, string $grossText): void
    {
        $xml = $this->write($this->privateCustomer([
            'line' => ['unit_price_cents' => $net],
            'amounts' => ['subtotal_cents' => $net, 'vat_cents' => $vat, 'total_cents' => $gross],
        ]));

        $this->assertValidAgainstSchema($xml);
        $this->assertValues($this->parse($xml), [
            self::SUMMATION.'/ram:LineTotalAmount' => $netText,
            self::SUMMATION.'/ram:TaxTotalAmount' => $vatText,
            self::SUMMATION.'/ram:GrandTotalAmount' => $grossText,
            self::SUMMATION.'/ram:TotalPrepaidAmount' => $grossText,
            self::SUMMATION.'/ram:DuePayableAmount' => '0.00',
        ]);
    }

    /**
     * @return array<string, array{array<string, mixed>}>
     */
    public static function inconsistentAmounts(): array
    {
        return [
            // 9,99 € : 8,33 × 20 % = 1,67 €, ce qui donnerait 10,00 € (BR-CO-17 tolère 1 €).
            '9,99 € ne tombe pas juste' => [['line' => ['unit_price_cents' => 833], 'amounts' => ['subtotal_cents' => 833, 'vat_cents' => 166, 'total_cents' => 999]]],
            'ligne différente du total HT' => [['line' => ['unit_price_cents' => 400]]],
            'quantité nulle' => [['line' => ['quantity' => 0]]],
            'taux nul en catégorie S' => [['line' => ['unit_price_cents' => 490], 'amounts' => ['subtotal_cents' => 490, 'vat_cents' => 0, 'vat_rate_bp' => 0]]],
        ];
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    #[DataProvider('inconsistentAmounts')]
    public function test_inconsistent_amounts_are_refused(array $overrides): void
    {
        $this->expectException(InconsistentInvoiceAmountsException::class);

        $this->write($this->privateCustomer($overrides));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function hostileTexts(): array
    {
        return [
            'caractères spéciaux' => ['Dupont & Fils <"l\'Atelier"> 😀 éàç'],
            'balise fermante' => ['</ram:Name><ram:Name>pirate'],
            'DOCTYPE et entité externe' => ['<!DOCTYPE x [<!ENTITY a SYSTEM "file:///etc/passwd">]>&a;'],
            'fin de CDATA' => [']]><pirate/>'],
            'référence de caractère' => ['&#x0; &amp; &lt;'],
        ];
    }

    #[DataProvider('hostileTexts')]
    public function test_user_text_stays_text(string $text): void
    {
        $xml = $this->write($this->privateCustomer([
            'customer' => ['name' => $text, 'address' => ['street' => $text, 'city' => $text]],
        ]));
        $this->assertValidAgainstSchema($xml);
        $buyer = self::AGREEMENT.'/ram:BuyerTradeParty';

        $this->assertValues($this->parse($xml), [
            $buyer.'/ram:Name' => $text,
            $buyer.'/ram:PostalTradeAddress/ram:LineOne' => $text,
            $buyer.'/ram:PostalTradeAddress/ram:CityName' => $text,
        ]);
        $this->assertSame(
            $this->parse($this->write($this->privateCustomer()))->query('//*')?->length,
            $this->parse($xml)->query('//*')?->length,
        );
    }

    public function test_characters_forbidden_in_xml_are_removed(): void
    {
        $xml = $this->write($this->privateCustomer([
            'customer' => ['name' => "Ali\u{0000}ce\u{000B} \u{FFFE}Martin\u{001F}\xB1"],
        ]));

        $this->assertValidAgainstSchema($xml);
        $name = $this->parse($xml)->query(self::AGREEMENT.'/ram:BuyerTradeParty/ram:Name')?->item(0)?->textContent;
        $this->assertStringStartsWith('Alice Martin', (string) $name);
    }

    /**
     * Fichier de référence : toute différence de sortie doit être voulue. Pour le régénérer,
     * écrire à la main le résultat de `write($this->companyCustomer())` dans le fichier, le
     * relire ligne à ligne et le repasser au validateur Schematron (docs/comptes-rendus/23.3.md).
     */
    public function test_the_reference_invoice_is_unchanged(): void
    {
        $reference = base_path('tests/Fixtures/invoices/cii-reference.xml');

        $this->assertStringEqualsFile($reference, $this->write($this->companyCustomer()));
    }
}
