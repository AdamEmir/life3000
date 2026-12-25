<?php

namespace App\Modules\Vehicles\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Llm\Services\LlmDrafts;
use App\Modules\Vehicles\Data\OdometerReadingData;
use App\Modules\Vehicles\Data\ServiceRecordData;
use App\Modules\Vehicles\Data\ServiceTypeData;
use App\Modules\Vehicles\Data\VehicleData;
use App\Modules\Vehicles\Http\Requests\StoreVehicleRequest;
use App\Modules\Vehicles\Http\Requests\UpdateVehicleRequest;
use App\Modules\Vehicles\Models\ServiceType;
use App\Modules\Vehicles\Services\UpcomingServices;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The user's cars: list, page, add, edit, delete.
 */
class VehicleController extends Controller
{
    /**
     * List the cars by name, each with its most urgent status and next service.
     */
    public function index(Request $request, UpcomingServices $upcoming): Response
    {
        $user = $request->user();
        $today = $user->today();

        return Inertia::render('vehicles/Index', [
            'vehicles' => $user->vehicles()->with(UpcomingServices::RELATIONS)->orderBy('name')->get()
                ->map(fn ($vehicle) => VehicleData::from($vehicle, $upcoming->forVehicle($vehicle, $today), $today))
                ->values()->all(),
            'today' => $today->toDateString(),
        ]);
    }

    /**
     * Add a car with its current odometer, tracking the catalogue's default services.
     *
     * Refused: 422 on validation.
     */
    public function store(StoreVehicleRequest $request): RedirectResponse
    {
        $user = $request->user();
        $data = $request->validated();

        $vehicle = DB::transaction(function () use ($user, $data) {
            $vehicle = $user->vehicles()->create($data);
            $vehicle->odometerReadings()->create(['read_on' => $user->today(), 'km' => $data['odometer_km']]);

            foreach (ServiceType::catalogue()->where('tracked_by_default', true)->get() as $type) {
                $vehicle->schedules()->create([
                    'service_type_id' => $type->id,
                    'interval_km' => $type->default_interval_km,
                    'interval_months' => $type->default_interval_months,
                ]);
            }

            return $vehicle;
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Car added.')]);

        return to_route('vehicles.show', $vehicle->id);
    }

    /**
     * Show a car: what's due, its service history (newest first, 20 a page), odometer readings and the services the
     * user can pick, and aiAvailable (whether receipt scanning is offered).
     *
     * Refused: 404 when the car is not the user's.
     */
    public function show(Request $request, int $vehicle, UpcomingServices $upcoming, LlmDrafts $drafts): Response
    {
        $user = $request->user();
        $today = $user->today();
        $car = $user->vehicles()->with(UpcomingServices::RELATIONS)->findOrFail($vehicle);
        $overview = $upcoming->forVehicle($car, $today);

        $types = ServiceType::visibleTo($user)->get()->map(ServiceTypeData::fromType(...))->all();
        usort($types, fn (ServiceTypeData $a, ServiceTypeData $b) => [$a->isCustom, mb_strtolower($a->name)] <=> [$b->isCustom, mb_strtolower($b->name)]);

        return Inertia::render('vehicles/Show', [
            'vehicle' => VehicleData::from($car, $overview, $today),
            'upcoming' => $overview->services,
            'readings' => $car->odometerReadings->sortByDesc(fn ($r) => $r->read_on->toDateString())->take(20)
                ->map(OdometerReadingData::fromReading(...))->values()->all(),
            'records' => $car->serviceRecords()->with('items.serviceType')->orderByDesc('serviced_on')->paginate(20)
                ->withQueryString()->through(ServiceRecordData::fromRecord(...)),
            'serviceTypes' => $types,
            'today' => $today->toDateString(),
            'aiAvailable' => $drafts->available(),
        ]);
    }

    /**
     * Edit a car's name and details.
     *
     * Refused: 404 when the car is not the user's; 422 on validation.
     */
    public function update(UpdateVehicleRequest $request, int $vehicle): RedirectResponse
    {
        $request->user()->vehicles()->findOrFail($vehicle)->update($request->validated());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Car updated.')]);

        return back();
    }

    /**
     * Delete a car with its readings, schedules and service history.
     *
     * Refused: 404 when the car is not the user's.
     */
    public function destroy(Request $request, int $vehicle): RedirectResponse
    {
        $request->user()->vehicles()->findOrFail($vehicle)->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Car deleted.')]);

        return to_route('vehicles.index');
    }
}
