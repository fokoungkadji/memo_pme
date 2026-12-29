<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Tâche 23.4 : le XML d'une facture qui a échoué est rejoué. Les factures déjà émises gardent
     * `xml_failed_at` à NULL : elles ne sont donc jamais reprises (pas de génération rétroactive).
     */
    public function up(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            $table->timestamp('xml_failed_at')->nullable()->after('xml_path');
            $table->unsignedTinyInteger('xml_attempts')->default(0)->after('xml_failed_at');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            $table->dropColumn(['xml_failed_at', 'xml_attempts']);
        });
    }
};
