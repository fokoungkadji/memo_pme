<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Heure du premier morceau de texte reçu. Une question qui reçoit déjà du texte donne un
     * signe de vie à chaque morceau : son ticket expire vite si le processus meurt, au lieu
     * de bloquer la file (commune à tous les comptes) jusqu'au délai du modèle.
     */
    public function up(): void
    {
        Schema::table('ai_queue_tickets', function (Blueprint $table) {
            $table->timestamp('streaming_at')->nullable()->after('started_at');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('ai_queue_tickets', function (Blueprint $table) {
            $table->dropColumn('streaming_at');
        });
    }
};
