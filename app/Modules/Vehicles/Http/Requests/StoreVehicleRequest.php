<?php

namespace App\Modules\Vehicles\Http\Requests;

use App\Concerns\NormalisesInteger;

/**
 * Validates a new car and its current odometer.
 */
class StoreVehicleRequest extends UpdateVehicleRequest
{
    use NormalisesInteger;

    /**
     * Clean the car fields, and accept "45,000" for the odometer.
     */
    protected function prepareForValidation(): void
    {
        parent::prepareForValidation();
        $this->normaliseInteger(['odometer_km']);
    }

    /**
     * The car fields plus its current odometer.
     *
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'odometer_km' => ['required', 'integer', 'between:0,2000000'],
        ];
    }
}
