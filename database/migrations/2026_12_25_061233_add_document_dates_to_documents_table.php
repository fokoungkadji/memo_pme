<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Date d'un document (tâche 20.3), transmise au modèle avec chaque extrait pour qu'il
     * privilégie l'information la plus récente : la date de dépôt ne suffit pas (des documents
     * déposés le même jour peuvent dater d'années différentes). `detected_date` est trouvée au
     * début du texte à chaque extraction ; `user_date` est saisie par l'utilisateur et l'emporte.
     * Sans l'une ni l'autre, la date de dépôt sert de repli. Les documents déjà extraits restent
     * sans date trouvée jusqu'à leur prochaine extraction (documents:reextract).
     */
    public function up(): void
    {
        Schema::table('documents', function (Blueprint $table) {
            $table->date('detected_date')->nullable()->after('extracted_at');
            $table->date('user_date')->nullable()->after('detected_date');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('documents', function (Blueprint $table) {
            $table->dropColumn(['detected_date', 'user_date']);
        });
    }
};
