<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * La taille du vecteur vient de EMBED_DIM : changer de modèle d'embeddings
     * impose de modifier cette colonne et de recalculer tous les embeddings.
     */
    public function up(): void
    {
        $dimensions = (int) config('ai.embeddings.dim');

        if ($dimensions < 1) {
            throw new RuntimeException(
                'EMBED_DIM doit être défini dans le .env avant de créer document_chunks (768 pour nomic-embed-text).'
            );
        }

        Schema::create('document_chunks', function (Blueprint $table) use ($dimensions) {
            $table->id();
            $table->foreignId('document_id');
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('position');
            $table->text('content');
            $table->vector('embedding', $dimensions)->index();
            $table->timestamps();

            $table->unique(['document_id', 'position']);
            // Le propriétaire du morceau doit être celui du document.
            $table->foreign(['document_id', 'user_id'])->references(['id', 'user_id'])->on('documents')->cascadeOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('document_chunks');
    }
};
