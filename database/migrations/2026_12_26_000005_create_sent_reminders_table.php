<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The send-once log: a row claims (user, type, subject, due key) so the reminder is pushed only once.
     */
    public function up(): void
    {
        Schema::create('sent_reminders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('type', 40);
            $table->string('subject', 100);
            $table->string('due_key', 100);
            $table->timestamp('created_at')->useCurrent();

            $table->unique(['user_id', 'type', 'subject', 'due_key'], 'sent_reminders_once');
            $table->index('created_at');
        });
    }

    /**
     * Drop the table.
     */
    public function down(): void
    {
        Schema::dropIfExists('sent_reminders');
    }
};
