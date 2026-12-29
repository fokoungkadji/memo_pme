<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // Tâche 22.2 : l'ajout d'un prix à la grille tarifaire de l'IA désigne sa ligne par son identifiant seulement.
        // La colonne garde ses attributs d'origine : nullable, placée après `action`.
        Schema::table('activity_logs', function (Blueprint $table) {
            $table->enum('subject_type', ['user', 'document', 'invoice', 'conversation', 'ai_pricing'])->nullable()->after('action')->change();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::table('activity_logs')->where('subject_type', 'ai_pricing')->update(['subject_type' => null, 'subject_id' => null]);

        Schema::table('activity_logs', function (Blueprint $table) {
            $table->enum('subject_type', ['user', 'document', 'invoice', 'conversation'])->nullable()->after('action')->change();
        });
    }
};
