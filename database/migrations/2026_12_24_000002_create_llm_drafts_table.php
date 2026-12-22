<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Short-lived AI estimates the page polls: user content (text, photo path, result) and status, pruned after 24 h.
     */
    public function up(): void
    {
        Schema::create('llm_drafts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('task', 30);
            $table->string('status', 10)->default('pending');
            $table->string('input_text', 1000)->nullable();
            $table->string('photo_path')->nullable();
            $table->jsonb('context')->nullable();
            $table->jsonb('result')->nullable();
            $table->string('error', 30)->nullable();
            $table->timestampTz('started_at');
            $table->timestampTz('consumed_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'task', 'status']);
        });
    }

    /**
     * Drop the table.
     */
    public function down(): void
    {
        Schema::dropIfExists('llm_drafts');
    }
};
