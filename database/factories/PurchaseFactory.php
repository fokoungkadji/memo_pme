<?php

namespace Database\Factories;

use App\Enums\PaymentStatus;
use App\Enums\PurchaseType;
use App\Models\Purchase;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Purchase>
 */
class PurchaseFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'type' => PurchaseType::CreditPack,
            'label' => 'Pack de 50 crédits',
            'credits' => 50,
            'amount_cents' => 990,
            'currency' => 'EUR',
            'status' => PaymentStatus::Paid,
            'payment_reference' => Str::uuid()->toString(),
            'paid_at' => now(),
        ];
    }
}
