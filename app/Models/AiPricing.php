<?php

namespace App\Models;

use Database\Factories\AiPricingFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

#[Table('ai_pricing')]
#[Fillable(['model', 'input_price_per_million', 'output_price_per_million', 'currency'])]
class AiPricing extends Model
{
    /** @use HasFactory<AiPricingFactory> */
    use HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'input_price_per_million' => 'decimal:6',
            'output_price_per_million' => 'decimal:6',
        ];
    }
}
