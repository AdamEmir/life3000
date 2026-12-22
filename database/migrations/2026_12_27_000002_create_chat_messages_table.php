<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The chat over the user's own logs: the user's questions (always ready) and the model's answers.
     *
     * At most one pending answer per user, enforced by a partial unique index.
     */
    public function up(): void
    {
        Schema::create('chat_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('role', 10);
            $table->text('content')->nullable();
            $table->string('status', 10);
            $table->string('error', 30)->nullable();
            $table->timestamps();

            $table->index(['user_id', 'id']);
        });

        DB::statement('CREATE UNIQUE INDEX chat_messages_one_pending ON chat_messages (user_id) WHERE status = \'pending\'');
    }

    /**
     * Drop the table.
     */
    public function down(): void
    {
        Schema::dropIfExists('chat_messages');
    }
};
