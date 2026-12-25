<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Quiet hours: local wall-clock times in the user's time zone between which no push goes out. Both null means
     * quiet hours are off; existing users get the same 22:00 to 07:00 default as new ones.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->time('quiet_from')->nullable()->default('22:00');
            $table->time('quiet_until')->nullable()->default('07:00');
        });
    }

    /**
     * Drop the columns.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['quiet_from', 'quiet_until']);
        });
    }
};
