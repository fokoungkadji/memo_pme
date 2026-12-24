<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * File d'attente des questions envoyées au modèle (OLLAMA_NUM_PARALLEL=1 : une à la fois).
     * Un ticket ne contient ni la question ni la réponse : seulement qui attend, depuis quand,
     * et si c'est son tour. Géré par App\Ai\Queue\GenerationQueue ; sans modèle Eloquent.
     */
    public function up(): void
    {
        Schema::create('ai_queue_tickets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();
            $table->timestamp('heartbeat_at')->useCurrent()->index();
            $table->timestamp('started_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_queue_tickets');
    }
};
