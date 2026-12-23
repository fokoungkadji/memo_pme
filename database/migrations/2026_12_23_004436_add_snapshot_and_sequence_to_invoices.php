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
        // Copie figée de la facture (tâche 16) : totaux en colonnes (centimes) et toutes les
        // informations affichées en JSON. Seuls pdf_path, xml_path et emailed_at changent ensuite.
        Schema::table('invoices', function (Blueprint $table) {
            $table->unsignedInteger('subtotal_cents')->after('issued_at');
            $table->unsignedInteger('vat_cents')->after('subtotal_cents');
            $table->unsignedInteger('total_cents')->after('vat_cents');
            $table->unsignedSmallInteger('vat_rate_bp')->after('total_cents');
            $table->char('currency', 3)->default('EUR')->after('vat_rate_bp');
            $table->json('data')->after('currency');
            $table->timestamp('emailed_at')->nullable()->after('xml_path');
        });

        // Compteur de numéros de facture : une ligne par année, verrouillée à chaque émission.
        Schema::create('invoice_sequences', function (Blueprint $table) {
            $table->unsignedSmallInteger('year')->primary();
            $table->unsignedInteger('last_number')->default(0);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('invoice_sequences');

        Schema::table('invoices', function (Blueprint $table) {
            $table->dropColumn(['subtotal_cents', 'vat_cents', 'total_cents', 'vat_rate_bp', 'currency', 'data', 'emailed_at']);
        });
    }
};
