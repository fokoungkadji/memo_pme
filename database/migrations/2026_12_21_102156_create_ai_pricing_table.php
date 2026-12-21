<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('ai_pricing', function (Blueprint $table) {
            $table->id();
            $table->string('model')->unique();
            $table->decimal('input_price_per_million', 12, 6);
            $table->decimal('output_price_per_million', 12, 6);
            $table->char('currency', 3)->default('EUR');
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('ai_pricing');
    }
};
