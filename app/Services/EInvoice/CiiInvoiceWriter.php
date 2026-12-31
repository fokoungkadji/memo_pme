<?php

namespace App\Services\EInvoice;

use App\Exceptions\IncompleteInvoiceDataException;
use App\Exceptions\InconsistentInvoiceAmountsException;
use App\Support\InvoiceData;
use App\Support\PostalAddress;
use App\Support\SingleLine;
use Carbon\CarbonImmutable;
use DOMDocument;
use DOMElement;

/**
 * Facture électronique au format CII (UN/CEFACT D16B), profil EN 16931 : le XML que Factur-X
 * intègre au PDF. Tout vient de la copie figée de la facture, jamais du compte ni de la
 * configuration de la facturation (seul le fuseau d'affichage est lu, comme pour le PDF).
 *
 * Le document est construit avec DOM : les textes sont des nœuds texte, donc échappés. Aucun
 * XML n'est relu ici. L'ordre des éléments est imposé par le schéma.
 * Choix du format et validation : docs/facturation.md § 4 et § 5.
 */
class CiiInvoiceWriter
{
    private const string NS_INVOICE = 'urn:un:unece:uncefact:data:standard:CrossIndustryInvoice:100';

    private const string NS_AGGREGATE = 'urn:un:unece:uncefact:data:standard:ReusableAggregateBusinessInformationEntity:100';

    private const string NS_DATA = 'urn:un:unece:uncefact:data:standard:UnqualifiedDataType:100';

    private const string GUIDELINE = 'urn:cen.eu:en16931:2017';

    private const string TYPE_INVOICE = '380';

    private const string VAT_TYPE = 'VAT';

    private const string VAT_CATEGORY_STANDARD = 'S';

    private const string UNIT_ONE = 'C62';

    private const string SIREN_SCHEME = '0002';

    private const string VAT_SCHEME = 'VA';

    /** Format « AAAAMMJJ ». */
    private const string DATE_FORMAT = '102';

    private DOMDocument $document;

    /**
     * Données obligatoires présentes. Les montants ne sont vérifiés que par `write()`, qui peut
     * donc encore refuser la facture.
     */
    public function canGenerate(InvoiceData $invoice): bool
    {
        return $this->missingData($invoice) === [];
    }

    /**
     * Codes EN 16931 des données obligatoires absentes de la copie figée.
     *
     * @return list<string>
     */
    public function missingData(InvoiceData $invoice): array
    {
        $required = [
            'BT-1' => $invoice->number,
            'BT-5' => $invoice->currency,
            'BT-27' => $invoice->sellerName,
            'BT-30' => $this->identifier($invoice->sellerSiren),
            'BT-31' => $this->identifier($invoice->sellerVatNumber),
            'BT-40' => $invoice->sellerAddress?->countryCode,
            'BT-44' => $invoice->customerName,
            'BT-55' => $invoice->customerAddress?->countryCode,
            'BT-153' => $invoice->designation,
        ];

        return array_keys(array_filter($required, fn (?string $value): bool => $this->text($value) === ''));
    }

    /**
     * @throws IncompleteInvoiceDataException
     * @throws InconsistentInvoiceAmountsException
     */
    public function write(InvoiceData $invoice): string
    {
        $missing = $this->missingData($invoice);

        if ($missing !== []) {
            throw IncompleteInvoiceDataException::missing($missing);
        }

        $this->assertConsistentAmounts($invoice);

        $this->document = new DOMDocument('1.0', 'UTF-8');
        $this->document->formatOutput = true;

        $root = $this->document->createElementNS(self::NS_INVOICE, 'rsm:CrossIndustryInvoice');
        $this->document->appendChild($root);
        $root->setAttributeNS('http://www.w3.org/2000/xmlns/', 'xmlns:ram', self::NS_AGGREGATE);
        $root->setAttributeNS('http://www.w3.org/2000/xmlns/', 'xmlns:udt', self::NS_DATA);

        $context = $this->add($root, 'rsm:ExchangedDocumentContext');
        $this->add($this->add($context, 'ram:GuidelineSpecifiedDocumentContextParameter'), 'ram:ID', self::GUIDELINE);

        $this->addHeader($root, $invoice);

        $transaction = $this->add($root, 'rsm:SupplyChainTradeTransaction');
        $this->addLine($transaction, $invoice);
        $this->addParties($transaction, $invoice);
        $this->addDate(
            $this->add($this->add($transaction, 'ram:ApplicableHeaderTradeDelivery'), 'ram:ActualDeliverySupplyChainEvent'),
            'ram:OccurrenceDateTime',
            $invoice->soldAt,
        );
        $this->addSettlement($transaction, $invoice);

        return (string) $this->document->saveXML();
    }

    /**
     * BR-CO-10, 13, 15, 16 et 17 au centime près : le validateur tolère 1 € sur la TVA
     * (docs/facturation.md § 5.3).
     */
    private function assertConsistentAmounts(InvoiceData $invoice): void
    {
        $amounts = $invoice->amounts;

        if ($invoice->quantity < 1 || $invoice->quantity * $invoice->unitPriceCents !== $amounts->subtotalCents) {
            throw InconsistentInvoiceAmountsException::rule('BR-CO-10');
        }

        if ($amounts->subtotalCents + $amounts->vatCents !== $amounts->totalCents) {
            throw InconsistentInvoiceAmountsException::rule('BR-CO-15');
        }

        if ($amounts->vatRateBasisPoints <= 0) {
            throw InconsistentInvoiceAmountsException::rule('BR-S-05');
        }

        if (! $amounts->matchesEn16931Rounding()) {
            throw InconsistentInvoiceAmountsException::rule('BR-CO-17');
        }
    }

    private function addHeader(DOMElement $root, InvoiceData $invoice): void
    {
        $header = $this->add($root, 'rsm:ExchangedDocument');
        $this->add($header, 'ram:ID', $invoice->number);
        $this->add($header, 'ram:TypeCode', self::TYPE_INVOICE);
        $this->addDate($header, 'ram:IssueDateTime', $invoice->issuedAt);

        if ($this->text($invoice->note) !== '') {
            $this->add($this->add($header, 'ram:IncludedNote'), 'ram:Content', $invoice->note);
        }
    }

    private function addLine(DOMElement $transaction, InvoiceData $invoice): void
    {
        $line = $this->add($transaction, 'ram:IncludedSupplyChainTradeLineItem');
        $this->add($this->add($line, 'ram:AssociatedDocumentLineDocument'), 'ram:LineID', '1');
        $this->add($this->add($line, 'ram:SpecifiedTradeProduct'), 'ram:Name', $invoice->designation);

        $price = $this->add($this->add($line, 'ram:SpecifiedLineTradeAgreement'), 'ram:NetPriceProductTradePrice');
        $this->add($price, 'ram:ChargeAmount', $this->decimal($invoice->unitPriceCents));

        $delivery = $this->add($line, 'ram:SpecifiedLineTradeDelivery');
        $this->add($delivery, 'ram:BilledQuantity', (string) $invoice->quantity, ['unitCode' => self::UNIT_ONE]);

        $settlement = $this->add($line, 'ram:SpecifiedLineTradeSettlement');
        $tax = $this->add($settlement, 'ram:ApplicableTradeTax');
        $this->add($tax, 'ram:TypeCode', self::VAT_TYPE);
        $this->add($tax, 'ram:CategoryCode', self::VAT_CATEGORY_STANDARD);
        $this->add($tax, 'ram:RateApplicablePercent', $this->decimal($invoice->amounts->vatRateBasisPoints));

        $summation = $this->add($settlement, 'ram:SpecifiedTradeSettlementLineMonetarySummation');
        $this->add($summation, 'ram:LineTotalAmount', $this->decimal($invoice->amounts->subtotalCents));
    }

    private function addParties(DOMElement $transaction, InvoiceData $invoice): void
    {
        $agreement = $this->add($transaction, 'ram:ApplicableHeaderTradeAgreement');

        $this->addParty(
            $this->add($agreement, 'ram:SellerTradeParty'),
            $invoice->sellerName,
            $invoice->sellerSiren,
            null,
            $invoice->sellerAddress,
            $invoice->sellerVatNumber,
        );
        $this->addParty(
            $this->add($agreement, 'ram:BuyerTradeParty'),
            $invoice->customerName,
            $invoice->customerSiren,
            $invoice->customerContactName,
            $invoice->customerAddress,
            $invoice->customerVatNumber,
        );
    }

    private function addParty(DOMElement $party, string $name, ?string $siren, ?string $contact, ?PostalAddress $address, ?string $vatNumber): void
    {
        $this->add($party, 'ram:Name', $name);

        if ($this->identifier($siren) !== '') {
            $organization = $this->add($party, 'ram:SpecifiedLegalOrganization');
            $this->add($organization, 'ram:ID', $this->identifier($siren), ['schemeID' => self::SIREN_SCHEME]);
        }

        if ($this->text($contact) !== '') {
            $this->add($this->add($party, 'ram:DefinedTradeContact'), 'ram:PersonName', $contact);
        }

        if ($address !== null) {
            $this->addAddress($party, $address);
        }

        if ($this->identifier($vatNumber) !== '') {
            $registration = $this->add($party, 'ram:SpecifiedTaxRegistration');
            $this->add($registration, 'ram:ID', $this->identifier($vatNumber), ['schemeID' => self::VAT_SCHEME]);
        }
    }

    private function addAddress(DOMElement $party, PostalAddress $address): void
    {
        $element = $this->add($party, 'ram:PostalTradeAddress');
        $parts = [
            'ram:PostcodeCode' => $address->postalCode,
            'ram:LineOne' => $address->street,
            'ram:CityName' => $address->city,
            'ram:CountryID' => $address->countryCode,
        ];

        foreach ($parts as $name => $value) {
            if ($this->text($value) !== '') {
                $this->add($element, $name, $value);
            }
        }
    }

    private function addSettlement(DOMElement $transaction, InvoiceData $invoice): void
    {
        $amounts = $invoice->amounts;
        $settlement = $this->add($transaction, 'ram:ApplicableHeaderTradeSettlement');
        $this->add($settlement, 'ram:InvoiceCurrencyCode', $invoice->currency);

        if ($this->text($invoice->paymentMeansCode) !== '') {
            $means = $this->add($settlement, 'ram:SpecifiedTradeSettlementPaymentMeans');
            $this->add($means, 'ram:TypeCode', $invoice->paymentMeansCode);

            if ($this->text($invoice->paymentMethod) !== '') {
                $this->add($means, 'ram:Information', $invoice->paymentMethod);
            }
        }

        $tax = $this->add($settlement, 'ram:ApplicableTradeTax');
        $this->add($tax, 'ram:CalculatedAmount', $this->decimal($amounts->vatCents));
        $this->add($tax, 'ram:TypeCode', self::VAT_TYPE);
        $this->add($tax, 'ram:BasisAmount', $this->decimal($amounts->subtotalCents));
        $this->add($tax, 'ram:CategoryCode', self::VAT_CATEGORY_STANDARD);
        $this->add($tax, 'ram:RateApplicablePercent', $this->decimal($amounts->vatRateBasisPoints));

        if ($invoice->periodStartsAt !== null && $invoice->periodEndsAt !== null) {
            $period = $this->add($settlement, 'ram:BillingSpecifiedPeriod');
            $this->addDate($period, 'ram:StartDateTime', $invoice->periodStartsAt);
            $this->addDate($period, 'ram:EndDateTime', $invoice->periodEndsAt);
        }

        // La facture est émise après le paiement : tout est déjà payé.
        $summation = $this->add($settlement, 'ram:SpecifiedTradeSettlementHeaderMonetarySummation');
        $this->add($summation, 'ram:LineTotalAmount', $this->decimal($amounts->subtotalCents));
        $this->add($summation, 'ram:TaxBasisTotalAmount', $this->decimal($amounts->subtotalCents));
        $this->add($summation, 'ram:TaxTotalAmount', $this->decimal($amounts->vatCents), ['currencyID' => $invoice->currency]);
        $this->add($summation, 'ram:GrandTotalAmount', $this->decimal($amounts->totalCents));
        $this->add($summation, 'ram:TotalPrepaidAmount', $this->decimal($amounts->totalCents));
        $this->add($summation, 'ram:DuePayableAmount', $this->decimal(0));
    }

    private function addDate(DOMElement $parent, string $name, CarbonImmutable $date): void
    {
        $day = $date->setTimezone((string) config('app.display_timezone'))->format('Ymd');
        $this->add($this->add($parent, $name), 'udt:DateTimeString', $day, ['format' => self::DATE_FORMAT]);
    }

    /**
     * @param  array<string, string>  $attributes
     */
    private function add(DOMElement $parent, string $name, ?string $text = null, array $attributes = []): DOMElement
    {
        $namespace = match (strstr($name, ':', true)) {
            'rsm' => self::NS_INVOICE,
            'udt' => self::NS_DATA,
            default => self::NS_AGGREGATE,
        };
        $element = $this->document->createElementNS($namespace, $name);
        $parent->appendChild($element);

        foreach ($attributes as $attribute => $value) {
            $element->setAttribute($attribute, $this->text($value));
        }

        if ($text !== null) {
            $element->appendChild($this->document->createTextNode($this->text($text)));
        }

        return $element;
    }

    /**
     * Une ligne de texte sans caractère interdit par XML 1.0, même pour une copie figée
     * avant le nettoyage à la saisie.
     */
    private function text(?string $value): string
    {
        return SingleLine::clean(mb_scrub((string) $value, 'UTF-8'));
    }

    private function identifier(?string $value): string
    {
        return str_replace(' ', '', $this->text($value));
    }

    /**
     * Centimes (ou points de base) en nombre à deux décimales, en entiers seulement.
     */
    private function decimal(int $hundredths): string
    {
        return sprintf('%s%d.%02d', $hundredths < 0 ? '-' : '', intdiv(abs($hundredths), 100), abs($hundredths) % 100);
    }
}
