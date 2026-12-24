<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Indexation des documents (tâche 19.2).
     *
     * `document_chunks` garde, pour chaque morceau, sa place dans le texte, son
     * contexte (section, en-tête de tableau) et le modèle qui a calculé son vecteur :
     * si le modèle change, `embedding_model` repère les vecteurs à recalculer.
     * Aucune ligne n'existe avant cette tâche (rien n'écrivait dans la table).
     *
     * `document_chunk_drafts` est le brouillon d'une indexation en cours : les
     * vecteurs s'y accumulent lot par lot, et un seul échange (dans une transaction)
     * les recopie dans `document_chunks` à la fin. La recherche ne lit jamais le
     * brouillon : un document n'est donc jamais à moitié indexé.
     */
    public function up(): void
    {
        $dimensions = (int) config('ai.embeddings.dim');

        if ($dimensions < 1) {
            throw new RuntimeException(
                'EMBED_DIM doit être défini dans le .env avant de créer document_chunk_drafts (768 pour nomic-embed-text).'
            );
        }

        Schema::table('document_chunks', function (Blueprint $table) {
            $table->unsignedInteger('start_offset')->after('content');
            $table->unsignedInteger('end_offset')->after('start_offset');
            $table->string('section')->nullable()->after('end_offset');
            $table->text('table_header')->nullable()->after('section');
            $table->string('embedding_model', 100)->after('table_header');

            $table->index('embedding_model');
        });

        Schema::table('documents', function (Blueprint $table) {
            $table->enum('indexing_status', ['pending', 'processing', 'completed', 'failed'])
                ->default('pending')->after('extracted_at');
            $table->string('indexing_failure', 32)->nullable()->after('indexing_status');
            $table->unsignedInteger('indexing_processed')->default(0)->after('indexing_failure');
            $table->unsignedInteger('indexing_total')->nullable()->after('indexing_processed');
            // Identifiant du passage en cours : un passage remplacé (ou abandonné) s'arrête de lui-même.
            $table->uuid('indexing_run')->nullable()->after('indexing_total');
            $table->timestamp('indexed_at')->nullable()->after('indexing_run');

            $table->index('indexing_status');
        });

        Schema::create('document_chunk_drafts', function (Blueprint $table) use ($dimensions) {
            $table->id();
            $table->foreignId('document_id');
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->uuid('run_id');
            $table->unsignedInteger('position');
            $table->text('content');
            $table->unsignedInteger('start_offset');
            $table->unsignedInteger('end_offset');
            $table->string('section')->nullable();
            $table->text('table_header')->nullable();
            // Vide tant que le lot du morceau n'est pas calculé.
            $table->vector('embedding', $dimensions)->nullable();
            $table->string('embedding_model', 100)->nullable();

            $table->unique(['run_id', 'position']);
            $table->index('document_id');
            $table->foreign(['document_id', 'user_id'])->references(['id', 'user_id'])->on('documents')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('document_chunk_drafts');

        Schema::table('documents', function (Blueprint $table) {
            $table->dropIndex(['indexing_status']);
            $table->dropColumn([
                'indexing_status', 'indexing_failure', 'indexing_processed',
                'indexing_total', 'indexing_run', 'indexed_at',
            ]);
        });

        Schema::table('document_chunks', function (Blueprint $table) {
            $table->dropIndex(['embedding_model']);
            $table->dropColumn(['start_offset', 'end_offset', 'section', 'table_header', 'embedding_model']);
        });
    }
};
