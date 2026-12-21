<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->enum('role', ['user', 'admin'])->default('user')->after('password');
            $table->boolean('is_active')->default(true)->after('role');
            $table->unsignedInteger('credits_balance')->default(0)->after('is_active');
            $table->unsignedInteger('free_requests_left')->default(10)->after('credits_balance');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['role', 'is_active', 'credits_balance', 'free_requests_left']);
        });
    }
};
