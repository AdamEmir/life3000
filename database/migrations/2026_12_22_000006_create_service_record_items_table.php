<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The services done in one visit.
     *
     * A service type in use cannot be deleted on its own. The check is deferred to the end of the transaction:
     * deleting a user cascades to their types and, separately, to their records, and Postgres runs each cascade as its
     * own statement, so an immediate check would refuse the account deletion before the items are gone.
     */
    public function up(): void
    {
        Schema::create('service_record_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('service_record_id')->constrained()->cascadeOnDelete();
            $table->foreignId('service_type_id')->constrained()->noActionOnDelete()->deferrable()->initiallyImmediate(false);
            $table->decimal('cost', 10, 2)->nullable();
            $table->string('notes', 255)->nullable();
            $table->timestamps();

            $table->unique(['service_record_id', 'service_type_id']);
        });
    }

    /**
     * Drop the table.
     */
    public function down(): void
    {
        Schema::dropIfExists('service_record_items');
    }
};
