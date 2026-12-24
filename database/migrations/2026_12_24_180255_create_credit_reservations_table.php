<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Une ligne par question posée : la requête consommée (et sa source) est
     * réservée au début, puis confirmée ou rendue une seule fois. Le passage de
     * « reserved » à un état final se fait par un UPDATE conditionnel : un double
     * remboursement est impossible. Supprimée avec le compte.
     */
    public function up(): void
    {
        Schema::create('credit_reservations', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->enum('source', ['free', 'subscription', 'credits']);
            $table->enum('status', ['reserved', 'confirmed', 'refunded'])->default('reserved');
            $table->timestamp('settled_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'status', 'created_at']);
            $table->index(['status', 'created_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('credit_reservations');
    }
};
