<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Un abonnement reste utilisable jusqu'à `current_period_ends_at`, même résilié.
     * Un seul abonnement utilisable par compte : le service le garantit sous verrou
     * (MariaDB n'a pas d'index unique partiel). Supprimé avec le compte ; l'achat
     * initial, lui, est conservé pour la comptabilité.
     */
    public function up(): void
    {
        Schema::create('subscriptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('purchase_id')->nullable()->constrained()->nullOnDelete();
            $table->enum('status', ['active', 'cancelled', 'expired'])->default('active');
            $table->unsignedInteger('requests_per_period');
            $table->unsignedInteger('requests_left')->default(0);
            $table->timestamp('started_at');
            $table->timestamp('current_period_ends_at');
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'status']);
            $table->index(['status', 'current_period_ends_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('subscriptions');
    }
};
