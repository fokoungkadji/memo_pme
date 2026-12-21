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
        $number = 'FAC-'.fake()->unique()->numerify('######');

        return [
            'purchase_id' => Purchase::factory(),
            'number' => $number,
            'issued_at' => now(),
            'pdf_path' => "invoices/{$number}.pdf",
            'xml_path' => "invoices/{$number}.xml",
        ];
    }
}
