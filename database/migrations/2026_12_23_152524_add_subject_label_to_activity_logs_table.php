<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Nom de la cible au moment de l'action (recette stricte 3) : le titre d'un document
     * déposé, supprimé ou consulté. Le journal le montre même après un renommage ou une
     * suppression. Vide pour les autres cibles et pour les lignes écrites avant.
     */
    public function up(): void
    {
        Schema::table('activity_logs', function (Blueprint $table) {
            $table->string('subject_label', 255)->nullable()->after('subject_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('activity_logs', function (Blueprint $table) {
            $table->dropColumn('subject_label');
        });
    }
};
