<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A user's reusable foods, with kcal and macros per serving.
     */
    public function up(): void
    {
        Schema::create('saved_foods', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('name', 120);
            $table->decimal('serving_quantity', 8, 2)->default(1);
            $table->string('serving_unit', 20)->nullable();
            $table->unsignedInteger('kcal');
            $table->decimal('protein_g', 5, 1)->default(0);
            $table->decimal('carbs_g', 5, 1)->default(0);
            $table->decimal('fat_g', 5, 1)->default(0);
            $table->timestamps();

            $table->unique(['user_id', 'name']);
        });
    }

    /**
     * Drop the table.
     */
    public function down(): void
    {
        Schema::dropIfExists('saved_foods');
    }
};
