<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const USER_COLUMNS = [
        'billing_street', 'billing_postal_code', 'billing_city', 'billing_country',
        'billing_company_name', 'billing_siren', 'billing_vat_number',
    ];

    /**
     * Run the migrations.
     *
     * Facture électronique (tâche 23.2) : adresse de facturation au compte, et copie de
     * l'acheteur figée sur l'achat. Toutes les colonnes sont facultatives et aucune ligne
     * existante n'est réécrite : les factures émises ne changent pas.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('billing_street')->nullable();
            $table->string('billing_postal_code', 10)->nullable();
            $table->string('billing_city', 100)->nullable();
            $table->char('billing_country', 2)->nullable();
            $table->string('billing_company_name')->nullable();
            $table->char('billing_siren', 9)->nullable();
            $table->string('billing_vat_number', 15)->nullable();
        });

        Schema::table('purchases', function (Blueprint $table) {
            $table->json('billing_snapshot')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('purchases', function (Blueprint $table) {
            $table->dropColumn('billing_snapshot');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(self::USER_COLUMNS);
        });
    }
};
