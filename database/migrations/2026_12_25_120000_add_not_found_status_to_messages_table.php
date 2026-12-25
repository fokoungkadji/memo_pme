<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Tâche 20.5 : statut `not_found` d'une réponse « je ne trouve pas ». La colonne garde tous ses
     * attributs (enum, NULL autorisé, après `content`). `ai_requests.status` est une chaîne : rien à changer.
     */
    public function up(): void
    {
        DB::statement("ALTER TABLE messages MODIFY COLUMN status ENUM('completed', 'interrupted', 'failed', 'stopped', 'not_found') NULL AFTER content");
    }

    /**
     * Reverse the migrations.
     *
     * Les réponses « introuvable » deviennent « complète » (le texte reste lisible), puis l'ancien enum revient.
     */
    public function down(): void
    {
        DB::table('messages')->where('status', 'not_found')->update(['status' => 'completed']);
        DB::statement("ALTER TABLE messages MODIFY COLUMN status ENUM('completed', 'interrupted', 'failed', 'stopped') NULL AFTER content");
    }
};
