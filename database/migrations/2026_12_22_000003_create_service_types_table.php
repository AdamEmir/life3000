<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The service catalogue (user_id null, translated by name) plus each user's own service types.
     *
     * The catalogue is inserted here, not in a seeder, so every environment and every test database has it.
     */
    public function up(): void
    {
        Schema::create('service_types', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('key', 40)->nullable()->unique();
            $table->string('name', 60);
            $table->unsignedInteger('default_interval_km')->nullable();
            $table->unsignedSmallInteger('default_interval_months')->nullable();
            $table->boolean('tracked_by_default')->default(false);
            $table->timestamps();

            $table->unique(['user_id', 'name']);
        });

        $now = now();
        $catalogue = [
            ['engine_oil', 'Engine oil', 10000, 6, true],
            ['oil_filter', 'Oil filter', 10000, 6, true],
            ['air_filter', 'Air filter', 20000, 12, true],
            ['cabin_filter', 'Cabin air filter', 20000, 12, false],
            ['tyre_rotation', 'Tyre rotation', 10000, 6, true],
            ['wheel_alignment', 'Wheel alignment', 10000, 12, false],
            ['brake_pads', 'Brake pads', 30000, 24, false],
            ['brake_fluid', 'Brake fluid', null, 24, false],
            ['battery', 'Battery', null, 24, true],
            ['aircond', 'Aircond service', null, 12, false],
            ['spark_plugs', 'Spark plugs', 40000, 36, false],
            ['gearbox_oil', 'Gearbox oil', 40000, 24, false],
            ['coolant', 'Coolant', 40000, 24, false],
            ['timing_belt', 'Timing belt', 100000, 60, false],
        ];

        DB::table('service_types')->insert(array_map(fn (array $row) => [
            'user_id' => null,
            'key' => $row[0],
            'name' => $row[1],
            'default_interval_km' => $row[2],
            'default_interval_months' => $row[3],
            'tracked_by_default' => $row[4],
            'created_at' => $now,
            'updated_at' => $now,
        ], $catalogue));
    }

    /**
     * Drop the table.
     */
    public function down(): void
    {
        Schema::dropIfExists('service_types');
    }
};
