<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * One meal per Save: a batch of foods eaten on one day. The client key makes a retried Save idempotent.
     */
    public function up(): void
    {
        Schema::create('meals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->date('eaten_on');
            $table->string('meal_type', 10);
            $table->string('source', 20)->default('manual');
            $table->string('photo_path')->nullable();
            $table->string('notes', 500)->nullable();
            $table->uuid('client_key');
            $table->timestamps();

            $table->unique(['user_id', 'client_key']);
            $table->index(['user_id', 'eaten_on']);
        });
    }

    /**
     * Drop the table.
     */
    public function down(): void
    {
        Schema::dropIfExists('meals');
    }
};
