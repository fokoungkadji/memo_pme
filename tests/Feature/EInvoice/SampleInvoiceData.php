<?php

namespace Tests\Feature\EInvoice;

use App\Support\InvoiceData;

/**
 * Copies figées de factures types, au format enregistré dans `invoices.data` (tout est fictif).
 */
trait SampleInvoiceData
{
    /**
     * @param  array<string, mixed>  $overrides  clés remplacées en profondeur
     */
    private function privateCustomer(array $overrides = []): InvoiceData
    {
        return InvoiceData::fromArray(array_replace_recursive([
            'number' => 'MEMO-2026-000007',
            'issued_at' => '2026-12-29T10:00:00+00:00',
            'sold_at' => '2026-12-29T09:59:00+00:00',
            'seller' => [
                'name' => 'Mémo_PME Démonstration (société fictive)',
                'address_lines' => ['12 rue de l’Exemple', '75000 Paris', 'France'],
                'siren' => '000 000 000',
                'vat_number' => 'FR00 000000000',
                'email' => 'facturation@example.test',
                'address' => ['street' => '12 rue de l’Exemple', 'postal_code' => '75000', 'city' => 'Paris', 'country' => 'FR'],
            ],
            'customer' => [
                'name' => 'Alice Martin',
                'email' => 'alice@example.test',
                'address' => ['street' => '3 rue des Essais', 'postal_code' => '69000', 'city' => 'Lyon', 'country' => 'FR'],
            ],
            'line' => ['designation' => 'Pack de 50 requêtes', 'quantity' => 1, 'unit_price_cents' => 408],
            'amounts' => ['subtotal_cents' => 408, 'vat_cents' => 82, 'total_cents' => 490, 'vat_rate_bp' => 2000],
            'currency' => 'EUR',
            'payment_method' => 'Paiement simulé (démonstration)',
            'note' => 'Document de démonstration, paiement simulé, sans valeur comptable',
            'payment_means_code' => '68',
        ], $overrides));
    }

    /**
     * Client professionnel, abonnement avec sa période : la facture du fichier de référence.
     */
    private function companyCustomer(): InvoiceData
    {
        return $this->privateCustomer([
            'customer' => [
                'name' => 'Atelier Fictif',
                'contact_name' => 'Alice Martin',
                'siren' => '000000018',
                'vat_number' => 'FR66000000018',
            ],
            'line' => ['designation' => 'Abonnement mensuel', 'unit_price_cents' => 825],
            'amounts' => ['subtotal_cents' => 825, 'vat_cents' => 165, 'total_cents' => 990],
            'period' => ['starts_at' => '2026-12-29T09:59:00+00:00', 'ends_at' => '2027-01-28T09:59:00+00:00'],
        ]);
    }
}
