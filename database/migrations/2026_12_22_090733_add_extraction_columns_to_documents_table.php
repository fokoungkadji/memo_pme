<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * État de l'extraction du texte (tâche 12). Les documents déjà présents passent
     * « en attente » : `php artisan documents:extract-pending` relance leur extraction.
     */
    public function up(): void
    {
        Schema::table('documents', function (Blueprint $table) {
            $table->enum('extraction_status', ['pending', 'processing', 'completed', 'failed'])
                ->default('pending')
                ->after('extracted_text');
            $table->string('extraction_failure', 32)->nullable()->after('extraction_status');
            $table->unsignedInteger('word_count')->nullable()->after('extraction_failure');
            $table->timestamp('extracted_at')->nullable()->after('word_count');

            $table->index('extraction_status');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('documents', function (Blueprint $table) {
            $table->dropIndex(['extraction_status']);
            $table->dropColumn(['extraction_status', 'extraction_failure', 'word_count', 'extracted_at']);
        });
    }
};
