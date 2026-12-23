<?php

namespace Database\Factories;

use App\Models\Invoice;
use App\Models\Purchase;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Invoice>
 */
class InvoiceFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $number = 'MEMO-2026-'.fake()->unique()->numerify('######');

        return [
            'purchase_id' => Purchase::factory(),
            'number' => $number,
            'issued_at' => now(),
            'subtotal_cents' => 408,
            'vat_cents' => 82,
            'total_cents' => 490,
            'vat_rate_bp' => 2000,
            'currency' => 'EUR',
            'data' => [
                'number' => $number,
                'issued_at' => now()->toIso8601String(),
                'sold_at' => now()->toIso8601String(),
                'seller' => [
                    'name' => 'Mémo_PME',
                    'address_lines' => ['12 rue de l\'Exemple', '75000 Paris', 'France'],
                    'siren' => '000 000 000',
                    'vat_number' => 'FR00 000000000',
                    'email' => 'facturation@example.test',
                ],
                'customer' => ['name' => 'Alice Martin', 'email' => 'alice@example.test'],
                'line' => ['designation' => 'Pack de 50 requêtes', 'quantity' => 1, 'unit_price_cents' => 408],
                'amounts' => ['subtotal_cents' => 408, 'vat_cents' => 82, 'total_cents' => 490, 'vat_rate_bp' => 2000],
                'currency' => 'EUR',
                'payment_method' => 'Paiement simulé (démonstration)',
            ],
            'pdf_path' => "2026/{$number}.pdf",
            'xml_path' => null,
        ];
    }
}
