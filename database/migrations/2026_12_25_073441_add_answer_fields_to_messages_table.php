<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Enregistrement d'une réponse de l'assistant (tâche 20.4). `status` n'a de sens que pour
     * une réponse (vide pour le message de l'utilisateur) : complète, interrompue (texte partiel
     * gardé), échouée ou arrêtée par l'utilisateur. `error_message` est le message français
     * montré à l'utilisateur, jamais un détail technique. `credit_reservation_id` relie la réponse
     * à la requête réservée (mise à NULL si la réservation est un jour supprimée).
     */
    public function up(): void
    {
        Schema::table('messages', function (Blueprint $table) {
            $table->enum('status', ['completed', 'interrupted', 'failed', 'stopped'])->nullable()->after('content');
            $table->text('error_message')->nullable()->after('status');
            $table->foreignUuid('credit_reservation_id')->nullable()->after('error_message')
                ->constrained('credit_reservations')->nullOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('messages', function (Blueprint $table) {
            $table->dropConstrainedForeignId('credit_reservation_id');
            $table->dropColumn(['status', 'error_message']);
        });
    }
};
