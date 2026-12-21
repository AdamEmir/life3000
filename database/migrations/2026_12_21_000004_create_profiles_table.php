<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * One body profile with daily targets per user.
     */
    public function up(): void
    {
        Schema::create('profiles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('height_cm');
            $table->string('sex');
            $table->date('birth_date');
            $table->string('activity_level');
            $table->string('goal');
            $table->decimal('goal_weight_kg', 5, 2)->nullable();
            $table->unsignedInteger('target_kcal');
            $table->unsignedInteger('target_protein_g');
            $table->unsignedInteger('target_carbs_g');
            $table->unsignedInteger('target_fat_g');
            $table->timestamps();
        });
    }

    /**
     * Drop the table.
     */
    public function down(): void
    {
        Schema::dropIfExists('profiles');
    }
};
