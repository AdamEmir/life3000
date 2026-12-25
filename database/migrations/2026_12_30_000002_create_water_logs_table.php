<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * One row per glass of water. The client key makes a retried tap idempotent and lets Undo name its glass.
     */
    public function up(): void
    {
        Schema::create('water_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->date('drunk_on');
            $table->unsignedSmallInteger('ml');
            $table->uuid('client_key');
            $table->timestamps();

            $table->unique(['user_id', 'client_key']);
            $table->index(['user_id', 'drunk_on']);
        });
    }

    /**
     * Drop the table.
     */
    public function down(): void
    {
        Schema::dropIfExists('water_logs');
    }
};
