<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The user's own daily water goal in ml (null: 35 ml per kg of the latest weight).
     */
    public function up(): void
    {
        Schema::table('profiles', function (Blueprint $table) {
            $table->unsignedSmallInteger('water_goal_ml')->nullable()->after('target_fat_g');
        });
    }

    /**
     * Drop the column.
     */
    public function down(): void
    {
        Schema::table('profiles', function (Blueprint $table) {
            $table->dropColumn('water_goal_ml');
        });
    }
};
