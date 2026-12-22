<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * One workshop visit per car per day, so a double-tapped Save cannot create two.
     */
    public function up(): void
    {
        Schema::create('service_records', function (Blueprint $table) {
            $table->id();
            $table->foreignId('vehicle_id')->constrained()->cascadeOnDelete();
            $table->date('serviced_on');
            $table->unsignedInteger('odometer_km');
            $table->string('workshop', 100)->nullable();
            $table->decimal('total_cost', 10, 2)->nullable();
            $table->string('notes', 1000)->nullable();
            $table->string('receipt_path')->nullable();
            $table->string('source', 20)->default('manual');
            $table->timestamps();

            $table->unique(['vehicle_id', 'serviced_on']);
        });
    }

    /**
     * Drop the table.
     */
    public function down(): void
    {
        Schema::dropIfExists('service_records');
    }
};
