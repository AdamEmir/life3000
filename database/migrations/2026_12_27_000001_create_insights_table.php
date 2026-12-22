<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Weekly insights: one row per user and local week (Monday to Sunday), claimed once and filled by a queued job.
     */
    public function up(): void
    {
        Schema::create('insights', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->date('period_start');
            $table->date('period_end');
            $table->string('status', 10)->default('pending');
            $table->jsonb('body')->nullable();
            $table->string('locale', 5);
            $table->string('model', 100)->nullable();
            $table->string('error', 30)->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'period_start'], 'insights_one_per_week');
            $table->index('created_at');
        });
    }

    /**
     * Drop the table.
     */
    public function down(): void
    {
        Schema::dropIfExists('insights');
    }
};
