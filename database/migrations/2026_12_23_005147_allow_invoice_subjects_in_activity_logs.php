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
        // Tâche 16 : un administrateur qui télécharge une facture la désigne comme cible.
        // La colonne garde ses attributs d'origine : nullable, placée après `action`.
        Schema::table('activity_logs', function (Blueprint $table) {
            $table->enum('subject_type', ['user', 'document', 'invoice'])->nullable()->after('action')->change();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::table('activity_logs')->where('subject_type', 'invoice')->update(['subject_type' => null, 'subject_id' => null]);

        Schema::table('activity_logs', function (Blueprint $table) {
            $table->enum('subject_type', ['user', 'document'])->nullable()->after('action')->change();
        });
    }
};
