<?php

namespace App\Modules\Vehicles\Http\Requests;

use App\Concerns\NormalisesInteger;
use App\Concerns\NormalisesMoney;
use App\Modules\Vehicles\Data\ServiceItemInput;
use App\Modules\Vehicles\Data\ServiceRecordInput;
use App\Modules\Vehicles\Models\ServiceRecord;
use App\Modules\Vehicles\Models\Vehicle;
use App\Modules\Vehicles\Rules\FitsOdometerHistory;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;
use Illuminate\Validation\Rules\Unique;

/**
 * Validates a service record and its items, for adding and for editing.
 */
class SaveServiceRecordRequest extends FormRequest
{
    use NormalisesInteger, NormalisesMoney;

    private ?Vehicle $vehicle = null;

    /**
     * Any authenticated user may log services for their own cars.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Accept "50,000" for the km and "RM 1,250.50" or "180,50" for costs.
     */
    protected function prepareForValidation(): void
    {
        $this->normaliseInteger(['odometer_km']);
        $this->normaliseMoney(['total_cost']);

        $items = $this->input('items');
        if (is_array($items)) {
            foreach ($items as $i => $item) {
                if (is_array($item) && is_string($item['cost'] ?? null)) {
                    $items[$i]['cost'] = self::money($item['cost']);
                }
            }
            $this->merge(['items' => $items]);
        }
    }

    /**
     * Rules; the car (and the record when editing) are looked up through the user first, so another user's is a 404.
     *
     * One record per car per day; the km must fit the car's history; items may use the catalogue or the user's own
     * types only. Costs keep at most 2 decimals (sen), so nothing is rounded away by the decimal(10,2) columns.
     *
     * @return array<string, list<string|ValidationRule|Unique|Exists>>
     */
    public function rules(): array
    {
        $vehicle = $this->vehicle();
        $record = $this->record();
        $userId = $this->user()->id;

        return [
            'serviced_on' => [
                'required', 'date', 'before_or_equal:'.$this->user()->today()->toDateString(),
                Rule::unique('service_records', 'serviced_on')->where('vehicle_id', $vehicle->id)->ignore($record?->id),
            ],
            'odometer_km' => [
                'bail', 'required', 'integer', 'between:0,2000000',
                new FitsOdometerHistory($vehicle, $this->input('serviced_on'), 'record', $record?->id),
            ],
            'workshop' => ['nullable', 'string', 'max:100'],
            'total_cost' => ['nullable', 'numeric', 'decimal:0,2', 'between:0,100000'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'items' => ['required', 'array', 'min:1', 'max:20'],
            'items.*.service_type_id' => [
                'required', 'integer', 'distinct',
                Rule::exists('service_types', 'id')->where(fn ($q) => $q->where(fn ($q) => $q->whereNull('user_id')->orWhere('user_id', $userId))),
            ],
            'items.*.cost' => ['nullable', 'numeric', 'decimal:0,2', 'between:0,100000'],
            'items.*.notes' => ['nullable', 'string', 'max:255'],
        ];
    }

    /**
     * The signed-in user's car from the route.
     */
    public function vehicle(): Vehicle
    {
        return $this->vehicle ??= $this->user()->vehicles()->findOrFail((int) $this->route('vehicle'));
    }

    /**
     * The record being edited (null when adding); it must belong to the route's car.
     */
    public function record(): ?ServiceRecord
    {
        $id = $this->route('record');

        return $id === null ? null : $this->vehicle()->serviceRecords()->findOrFail((int) $id);
    }

    /**
     * The validated input as a DTO for ServiceRecordWriter.
     */
    public function toInput(): ServiceRecordInput
    {
        $items = [];
        foreach ($this->array('items') as $item) {
            $items[] = new ServiceItemInput(
                (int) $item['service_type_id'],
                ($item['cost'] ?? '') === '' ? null : (string) $item['cost'],
                ($item['notes'] ?? '') === '' ? null : (string) $item['notes'],
            );
        }

        return new ServiceRecordInput(
            $this->string('serviced_on')->toString(),
            $this->integer('odometer_km'),
            $this->filled('workshop') ? $this->string('workshop')->toString() : null,
            $this->filled('total_cost') ? $this->string('total_cost')->toString() : null,
            $this->filled('notes') ? $this->string('notes')->toString() : null,
            $items,
        );
    }
}
