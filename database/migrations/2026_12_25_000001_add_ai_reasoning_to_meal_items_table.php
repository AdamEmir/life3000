<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The AI notes of a food: the portion the model assumed, one line per number and the portion multiplier.
     */
    public function up(): void
    {
        Schema::table('meal_items', function (Blueprint $table) {
            $table->jsonb('ai_reasoning')->nullable()->after('ai_confidence');
        });
    }

    public function down(): void
    {
        Schema::table('meal_items', function (Blueprint $table) {
            $table->dropColumn('ai_reasoning');
        });
    }
};
