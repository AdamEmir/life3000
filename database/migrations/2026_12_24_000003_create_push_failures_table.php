<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Failed web pushes for the admin health page: the push service host, status and a scrubbed reason only. No
     * endpoint path and no keys are ever stored.
     */
    public function up(): void
    {
        Schema::create('push_failures', function (Blueprint $table) {
            $table->id();
            $table->string('host', 255)->nullable();
            $table->smallInteger('status')->nullable();
            $table->boolean('expired');
            $table->string('reason', 200);
            $table->timestamp('created_at')->useCurrent()->index();
        });
    }

    /**
     * Drop the table.
     */
    public function down(): void
    {
        Schema::dropIfExists('push_failures');
    }
};
