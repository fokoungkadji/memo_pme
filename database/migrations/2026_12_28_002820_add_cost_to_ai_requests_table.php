<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Le coût d'une requête IA devient un entier en micro-euros (`estimated_cost_micros`, jamais de
     * virgule flottante), avec son état (`cost_status` : computed, estimated, no_price ou no_tokens) et
     * la ligne de la grille qui a servi (`ai_pricing_id`, pour retrouver le prix appliqué). Une ligne
     * dont le coût n'est pas encore calculé (avant cette tâche, ou calcul en panne) a `cost_status` NULL.
     *
     * L'ancienne colonne décimale `estimated_cost` n'est plus lue ni écrite, mais elle est GARDÉE pour
     * cette version : elle était vide partout (vérifié en production) et nullable. Le retour arrière du
     * déploiement remet l'ancien code sans annuler les migrations, et l'ancien code l'écrit : sans elle,
     * chaque enregistrement de réponse échouerait. La tâche 22.5 la retire.
     */
    public function up(): void
    {
        Schema::table('ai_requests', function (Blueprint $table) {
            $table->unsignedBigInteger('estimated_cost_micros')->nullable()->after('output_tokens');
            $table->string('cost_status', 16)->nullable()->after('estimated_cost_micros');
            $table->foreignId('ai_pricing_id')->nullable()->after('cost_status')->constrained('ai_pricing')->nullOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('ai_requests', function (Blueprint $table) {
            $table->dropConstrainedForeignId('ai_pricing_id');
            $table->dropColumn(['estimated_cost_micros', 'cost_status']);
        });
    }
};
