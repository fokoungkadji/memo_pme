<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

return new class extends Migration
{
    private const CHUNK_SIZE = 200;

    /**
     * Taille du fichier stocké (tâche 13) : l'espace disque du tableau de bord
     * d'administration se lit par un simple SUM(), sans parcourir le disque.
     *
     * Les documents déjà déposés reçoivent la taille de leur fichier ; un fichier
     * introuvable laisse la colonne vide (ce document ne compte pas dans le total).
     */
    public function up(): void
    {
        Schema::table('documents', function (Blueprint $table) {
            $table->unsignedBigInteger('size_bytes')->nullable()->after('type');
        });

        $disk = Storage::disk(config('documents.disk'));

        DB::table('documents')
            ->select(['id', 'file_path'])
            ->orderBy('id')
            ->chunkById(self::CHUNK_SIZE, function ($documents) use ($disk): void {
                foreach ($documents as $document) {
                    if (! $disk->exists($document->file_path)) {
                        continue;
                    }

                    DB::table('documents')
                        ->where('id', $document->id)
                        ->update(['size_bytes' => $disk->size($document->file_path)]);
                }
            });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('documents', function (Blueprint $table) {
            $table->dropColumn('size_bytes');
        });
    }
};
