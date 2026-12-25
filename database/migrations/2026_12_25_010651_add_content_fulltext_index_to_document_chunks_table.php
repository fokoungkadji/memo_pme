<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Recherche par mots-clés (tâche 20.2, App\Services\Rag\KeywordSearch) : index FULLTEXT
     * InnoDB sur le texte des morceaux. Réglages du serveur gardés par défaut (mots de 3
     * caractères au moins, mots vides anglais de MariaDB) ; les mots vides français sont
     * retirés de la question en PHP (KeywordQuery). L'interclassement de la colonne
     * (utf8mb4_unicode_ci) ignore accents et majuscules. Le premier index FULLTEXT d'une table
     * ajoute une colonne cachée (FTS_DOC_ID) et la reconstruit.
     */
    public function up(): void
    {
        Schema::table('document_chunks', function (Blueprint $table) {
            $table->fullText('content');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('document_chunks', function (Blueprint $table) {
            $table->dropFullText(['content']);
        });
    }
};
