<?php

namespace App\Modules\Account\Services;

use App\Models\User;
use App\Modules\Account\Support\CsvWriter;
use App\Modules\Nutrition\Models\Meal;
use App\Modules\Profile\Data\BodyStats;
use App\Modules\Profile\Services\TargetCalculator;
use App\Modules\Vehicles\Models\ServiceRecord;
use App\Modules\Vehicles\Models\Vehicle;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection;
use RuntimeException;
use Throwable;
use ZipArchive;

/**
 * Builds a ZIP of CSV files with everything a user has logged (no photos, AI insights or secrets).
 */
class DataExport
{
    public function __construct(private readonly TargetCalculator $targets) {}

    /**
     * Build the ZIP in a temp file and return its path; the caller deletes it after sending.
     *
     * @throws RuntimeException when the ZIP cannot be created or written
     */
    public function build(User $user): string
    {
        $dir = storage_path('app/tmp');
        is_dir($dir) || mkdir($dir, 0775, true);

        $path = tempnam($dir, 'export-');
        $zip = new ZipArchive;

        if ($path === false || $zip->open($path, ZipArchive::OVERWRITE) !== true) {
            $path === false || @unlink($path);

            throw new RuntimeException('Could not create the export file.');
        }

        try {
            $this->fill($zip, $user);
        } catch (Throwable $e) {
            @unlink($path);

            throw $e;
        }

        return $path;
    }

    private function fill(ZipArchive $zip, User $user): void
    {
        $files = [
            'meals.csv' => $this->meals($user),
            'my-foods.csv' => $this->myFoods($user),
            'weight.csv' => $this->weight($user),
            'body-measurements.csv' => $this->bodyMeasurements($user),
            'body-profile.csv' => $this->bodyProfile($user),
            'cars.csv' => $this->cars($user),
            'odometer.csv' => $this->odometer($user),
            'services.csv' => $this->services($user),
            'service-schedules.csv' => $this->schedules($user),
            'reminders.csv' => $this->reminders($user),
            'water.csv' => $this->water($user),
        ];

        foreach ($files as $name => $csv) {
            if (! $zip->addFromString($name, $csv)) {
                throw new RuntimeException("Could not add {$name} to the export.");
            }
        }

        if (! $zip->close()) {
            throw new RuntimeException('Could not write the export file.');
        }
    }

    private function stamp(User $user, ?CarbonInterface $at): ?string
    {
        return $at?->setTimezone($user->timezone)->format('Y-m-d H:i:s');
    }

    /**
     * The user's cars in one fixed order, so every car CSV lists them the same way.
     *
     * @param  array<array-key, mixed>  $with  Relations to eager load
     * @return Collection<int, Vehicle>
     */
    private function orderedCars(User $user, array $with = []): Collection
    {
        return $user->vehicles()->with($with)->orderBy('name')->orderBy('id')->get();
    }

    private function meals(User $user): string
    {
        $rows = function () use ($user) {
            $meals = $user->meals()->with('items')->orderBy('eaten_on')->orderBy('id')->lazy(200);

            /** @var Meal $meal */
            foreach ($meals as $meal) {
                foreach ($meal->items as $item) {
                    yield [
                        $meal->eaten_on->toDateString(), $meal->meal_type->value, $item->name,
                        $item->quantity, $item->unit, $item->kcal, $item->protein_g, $item->carbs_g, $item->fat_g,
                        $item->sugar_g, $item->added_sugar_g, $item->fibre_g, $item->sodium_mg,
                        $item->ai_confidence, $meal->source->value, $meal->notes, $this->stamp($user, $meal->created_at),
                    ];
                }
            }
        };

        return CsvWriter::write([
            'meal_date', 'meal_type', 'food_name', 'quantity', 'unit', 'kcal', 'protein_g', 'carbs_g', 'fat_g',
            'sugar_g', 'added_sugar_g', 'fibre_g', 'sodium_mg', 'ai_confidence', 'source', 'meal_notes', 'meal_created_at',
        ], $rows());
    }

    private function myFoods(User $user): string
    {
        $rows = $user->savedFoods()->orderBy('name')->orderBy('id')->get()->map(fn ($f) => [
            $f->name, $f->serving_quantity, $f->serving_unit, $f->kcal, $f->protein_g, $f->carbs_g, $f->fat_g,
            $f->sugar_g, $f->added_sugar_g, $f->fibre_g, $f->sodium_mg,
            $this->stamp($user, $f->created_at),
        ]);

        return CsvWriter::write(
            ['name', 'serving_quantity', 'serving_unit', 'kcal', 'protein_g', 'carbs_g', 'fat_g', 'sugar_g', 'added_sugar_g', 'fibre_g', 'sodium_mg', 'created_at'],
            $rows,
        );
    }

    private function weight(User $user): string
    {
        $rows = $user->weightEntries()->orderBy('measured_on')->orderBy('id')->get()->map(fn ($w) => [
            $w->measured_on->toDateString(), $w->weight_kg, $w->body_fat_pct, $w->note,
        ]);

        return CsvWriter::write(['measured_on', 'weight_kg', 'body_fat_pct', 'note'], $rows);
    }

    private function bodyMeasurements(User $user): string
    {
        $rows = $user->bodyMeasurements()->orderBy('measured_on')->orderBy('id')->get()->map(fn ($m) => [
            $m->measured_on->toDateString(), $m->waist_cm, $m->hip_cm, $m->chest_cm, $m->arm_cm, $m->neck_cm, $m->thigh_cm, $m->note,
        ]);

        return CsvWriter::write(['measured_on', 'waist_cm', 'hip_cm', 'chest_cm', 'arm_cm', 'neck_cm', 'thigh_cm', 'note'], $rows);
    }

    private function bodyProfile(User $user): string
    {
        $profile = $user->profile;
        $rows = [];

        if ($profile !== null) {
            $weight = $user->latestWeightEntry?->weight_kg;
            $calculated = $weight === null ? null : $this->targets->calculate(new BodyStats(
                $profile->sex,
                (int) $profile->height_cm,
                (int) $user->today()->diffInYears($profile->birth_date, true),
                (float) $weight,
                $profile->activity_level,
                $profile->goal,
            ));

            $rows[] = [
                $profile->height_cm, $profile->sex->value, $profile->birth_date->toDateString(),
                $profile->activity_level->value, $profile->goal->value, $profile->goal_weight_kg,
                $profile->target_kcal, $profile->target_protein_g, $profile->target_carbs_g, $profile->target_fat_g, $profile->water_goal_ml,
                $calculated?->kcal, $calculated?->proteinG, $calculated?->carbsG, $calculated?->fatG,
            ];
        }

        return CsvWriter::write([
            'height_cm', 'sex', 'birth_date', 'activity_level', 'goal', 'goal_weight_kg',
            'target_kcal', 'target_protein_g', 'target_carbs_g', 'target_fat_g', 'water_goal_ml',
            'calculated_kcal', 'calculated_protein_g', 'calculated_carbs_g', 'calculated_fat_g',
        ], $rows);
    }

    private function water(User $user): string
    {
        $rows = $user->waterLogs()->orderBy('drunk_on')->orderBy('id')->get()->map(fn ($w) => [
            $w->drunk_on->toDateString(), $w->ml, $this->stamp($user, $w->created_at),
        ]);

        return CsvWriter::write(['drunk_on', 'ml', 'created_at'], $rows);
    }

    private function cars(User $user): string
    {
        $rows = $this->orderedCars($user)->map(fn ($v) => [
            $v->id, $v->name, $v->make, $v->model, $v->year, $v->plate,
            $v->road_tax_expires_on?->toDateString(),
        ]);

        return CsvWriter::write(['id', 'name', 'make', 'model', 'year', 'plate', 'road_tax_expires_on'], $rows);
    }

    private function odometer(User $user): string
    {
        $rows = function () use ($user) {
            $cars = $this->orderedCars($user, ['odometerReadings' => fn ($q) => $q->orderBy('read_on')->orderBy('id')]);

            foreach ($cars as $car) {
                foreach ($car->odometerReadings as $reading) {
                    yield [$car->id, $car->name, $reading->read_on->toDateString(), $reading->km];
                }
            }
        };

        return CsvWriter::write(['car_id', 'car', 'read_on', 'km'], $rows());
    }

    private function services(User $user): string
    {
        $rows = function () use ($user) {
            $cars = $this->orderedCars($user, [
                'serviceRecords' => fn ($q) => $q->orderBy('serviced_on')->orderBy('id'),
                'serviceRecords.items.serviceType',
            ]);

            foreach ($cars as $car) {
                /** @var ServiceRecord $record */
                foreach ($car->serviceRecords as $record) {
                    $base = [$record->serviced_on->toDateString(), $car->id, $car->name, $record->odometer_km, $record->workshop];
                    $tail = [$record->total_cost, $record->source->value, $record->notes];

                    if ($record->items->isEmpty()) {
                        yield [...$base, null, null, null, ...$tail];
                    }

                    foreach ($record->items as $item) {
                        yield [...$base, $item->serviceType->displayName(), $item->cost, $item->notes, ...$tail];
                    }
                }
            }
        };

        return CsvWriter::write([
            'service_date', 'car_id', 'car', 'odometer_km', 'workshop', 'item', 'cost', 'item_notes',
            'record_total_cost', 'source', 'record_notes',
        ], $rows());
    }

    private function schedules(User $user): string
    {
        $rows = function () use ($user) {
            foreach ($this->orderedCars($user, ['schedules.serviceType']) as $car) {
                foreach ($car->schedules as $s) {
                    yield [$car->id, $car->name, $s->serviceType->displayName(), $s->interval_km, $s->interval_months];
                }
            }
        };

        return CsvWriter::write(['car_id', 'car', 'service', 'interval_km', 'interval_months'], $rows());
    }

    private function reminders(User $user): string
    {
        $rows = $user->reminderPreferences()->orderBy('type')->get()->map(fn ($r) => [
            $r->type, $r->enabled, $r->local_time,
        ]);

        return CsvWriter::write(['type', 'enabled', 'local_time'], $rows);
    }
}
