<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Suivi d'une requête IA (tâche 20.4) : une ligne par réponse, reliée à son message
     * (`message_id`, NULL si le message est supprimé : l'historique des coûts reste), avec son
     * statut (valeur de AnswerOutcome), sa durée, le délai avant le premier mot et le nombre de
     * citations inventées. Les tokens et le coût deviennent facultatifs : Ollama ne donne les
     * tokens qu'à la fin d'une génération menée jusqu'au bout, et le coût sera calculé par la
     * tâche 22.
     */
    public function up(): void
    {
        Schema::table('ai_requests', function (Blueprint $table) {
            $table->foreignId('message_id')->nullable()->after('user_id')->constrained()->nullOnDelete();
            $table->string('status', 32)->nullable()->after('currency');
            $table->unsignedInteger('duration_ms')->nullable()->after('status');
            $table->unsignedInteger('first_token_ms')->nullable()->after('duration_ms');
            $table->unsignedSmallInteger('invalid_citations')->default(0)->after('first_token_ms');

            $table->unsignedInteger('input_tokens')->nullable()->change();
            $table->unsignedInteger('output_tokens')->nullable()->change();
            $table->decimal('estimated_cost', 12, 6)->nullable()->change();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::table('ai_requests')->whereNull('input_tokens')->update(['input_tokens' => 0]);
        DB::table('ai_requests')->whereNull('output_tokens')->update(['output_tokens' => 0]);
        DB::table('ai_requests')->whereNull('estimated_cost')->update(['estimated_cost' => 0]);

        Schema::table('ai_requests', function (Blueprint $table) {
            $table->unsignedInteger('input_tokens')->nullable(false)->change();
            $table->unsignedInteger('output_tokens')->nullable(false)->change();
            $table->decimal('estimated_cost', 12, 6)->nullable(false)->change();
        });

        Schema::table('ai_requests', function (Blueprint $table) {
            $table->dropConstrainedForeignId('message_id');
            $table->dropColumn(['status', 'duration_ms', 'first_token_ms', 'invalid_citations']);
        });
    }
};
