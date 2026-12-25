<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Sugar, added sugar, fibre and sodium of a food, totals for the quantity eaten. Null means not known (a food
     * typed by hand, or one the AI could not tell), which is not the same as 0.
     */
    public function up(): void
    {
        Schema::table('meal_items', function (Blueprint $table) {
            $table->decimal('sugar_g', 5, 1)->nullable()->after('fat_g');
            $table->decimal('added_sugar_g', 5, 1)->nullable()->after('sugar_g');
            $table->decimal('fibre_g', 5, 1)->nullable()->after('added_sugar_g');
            $table->unsignedInteger('sodium_mg')->nullable()->after('fibre_g');
        });
    }

    /**
     * Drop the columns.
     */
    public function down(): void
    {
        Schema::table('meal_items', function (Blueprint $table) {
            $table->dropColumn(['sugar_g', 'added_sugar_g', 'fibre_g', 'sodium_mg']);
        });
    }
};
