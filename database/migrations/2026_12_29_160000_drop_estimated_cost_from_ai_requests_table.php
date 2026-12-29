<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Retire l'ancienne colonne décimale `estimated_cost`, vide partout (tâche 22.1 : le coût est dans
     * `estimated_cost_micros`). Elle était gardée pour qu'un retour arrière du déploiement vers l'ancien
     * code, qui l'écrivait, ne casse pas l'enregistrement des réponses. Depuis la 22.1, aucun code ne la
     * lit ni ne l'écrit (vérifié dans les trois dernières releases de la VM) : le retour arrière vers la
     * release précédente (22.4) reste sans risque.
     */
    public function up(): void
    {
        Schema::table('ai_requests', function (Blueprint $table) {
            $table->dropColumn('estimated_cost');
        });
    }

    /**
     * Reverse the migrations.
     *
     * Recrée la colonne, facultative comme avant (elle ne contenait aucune valeur).
     */
    public function down(): void
    {
        Schema::table('ai_requests', function (Blueprint $table) {
            $table->decimal('estimated_cost', 12, 6)->nullable()->after('output_tokens');
        });
    }
};
