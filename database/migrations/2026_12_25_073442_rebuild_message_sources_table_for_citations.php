<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Sources d'une réponse (tâche 20.4). Avant : une ligne par couple (réponse, morceau),
     * supprimée en cascade avec le morceau, donc effacée à chaque suppression ou réindexation du
     * document. Maintenant : la ligne survit. Elle garde le titre du document, le numéro de
     * citation, les positions et le score ; JAMAIS le texte de l'extrait (il se relit dans
     * `document_chunks` tant que le morceau existe). Quand le morceau ou le document disparaît,
     * `document_chunk_id` ou `document_id` passe à NULL (« Document supprimé » ou « passage
     * modifié » à l'affichage). `cited` distingue les extraits que la réponse cite de ceux qui
     * ont seulement été envoyés au modèle.
     *
     * La table n'était écrite par aucun code avant cette tâche (vide, vérifié en production) :
     * elle est reconstruite sans conversion.
     */
    public function up(): void
    {
        Schema::drop('message_sources');

        Schema::create('message_sources', function (Blueprint $table) {
            $table->id();
            $table->foreignId('message_id')->constrained()->cascadeOnDelete();
            $table->foreignId('document_chunk_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('document_id')->nullable()->constrained()->nullOnDelete();
            $table->string('document_title');
            $table->unsignedSmallInteger('citation_number');
            $table->boolean('cited')->default(false);
            $table->unsignedInteger('start_offset');
            $table->unsignedInteger('end_offset');
            $table->float('score')->nullable();

            $table->unique(['message_id', 'citation_number']);
        });
    }

    /**
     * Reverse the migrations.
     *
     * Les lignes dont le morceau a disparu ne peuvent pas être gardées dans l'ancien format
     * (clé primaire sur le morceau) : elles sont perdues.
     */
    public function down(): void
    {
        $rows = DB::table('message_sources')
            ->whereNotNull('document_chunk_id')
            ->get(['message_id', 'document_chunk_id', 'score'])
            ->map(fn (object $row): array => (array) $row)
            ->all();

        Schema::drop('message_sources');

        Schema::create('message_sources', function (Blueprint $table) {
            $table->foreignId('message_id')->constrained()->cascadeOnDelete();
            $table->foreignId('document_chunk_id')->constrained()->cascadeOnDelete();
            $table->float('score')->nullable();

            $table->primary(['message_id', 'document_chunk_id']);
        });

        foreach (array_chunk($rows, 500) as $chunk) {
            DB::table('message_sources')->insertOrIgnore($chunk);
        }
    }
};
