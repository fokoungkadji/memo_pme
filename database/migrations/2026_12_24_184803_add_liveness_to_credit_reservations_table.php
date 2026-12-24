<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Délai fixe de l'ancienne règle (attente + tous les essais + 120 s), pour les
     * réservations déjà présentes.
     */
    private const int PREVIOUS_STALE_SECONDS = 690;

    /**
     * Run the migrations.
     *
     * Signe de vie d'une question en cours (App\Enums\ReservationPhase) :
     * - alive_until : le compte ne peut pas poser d'autre question avant cette heure ;
     * - abandon_after : au-delà, la requête est rendue par ai:release-stale-reservations.
     * Les deux avancent à chaque étape de la réponse. Les réservations existantes gardent
     * l'ancienne règle (création + 690 s).
     */
    public function up(): void
    {
        Schema::table('credit_reservations', function (Blueprint $table) {
            $table->timestamp('alive_until')->nullable()->after('status');
            $table->timestamp('abandon_after')->nullable()->after('alive_until');

            $table->index(['user_id', 'status', 'alive_until']);
            $table->index(['status', 'abandon_after']);
        });

        DB::table('credit_reservations')->update([
            'alive_until' => DB::raw('DATE_ADD(created_at, INTERVAL '.self::PREVIOUS_STALE_SECONDS.' SECOND)'),
            'abandon_after' => DB::raw('DATE_ADD(created_at, INTERVAL '.self::PREVIOUS_STALE_SECONDS.' SECOND)'),
        ]);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('credit_reservations', function (Blueprint $table) {
            $table->dropIndex(['user_id', 'status', 'alive_until']);
            $table->dropIndex(['status', 'abandon_after']);
            $table->dropColumn(['alive_until', 'abandon_after']);
        });
    }
};
