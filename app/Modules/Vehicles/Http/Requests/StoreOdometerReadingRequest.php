<?php

namespace App\Modules\Vehicles\Http\Requests;

use App\Concerns\NormalisesInteger;
use App\Modules\Vehicles\Models\Vehicle;
use App\Modules\Vehicles\Rules\FitsOdometerHistory;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Validates an odometer reading against the date and the car's history.
 */
class StoreOdometerReadingRequest extends FormRequest
{
    use NormalisesInteger;

    private ?Vehicle $vehicle = null;

    /**
     * Any authenticated user may log readings for their own cars.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Accept "52,300" for the km.
     */
    protected function prepareForValidation(): void
    {
        $this->normaliseInteger(['km']);
    }

    /**
     * Rules; the car is looked up through the user, so another user's car is a 404 before validation.
     *
     * @return array<string, list<string|ValidationRule>>
     */
    public function rules(): array
    {
        return [
            'read_on' => ['required', 'date', 'before_or_equal:'.$this->user()->today()->toDateString()],
            'km' => ['bail', 'required', 'integer', 'between:0,2000000', new FitsOdometerHistory($this->vehicle(), $this->input('read_on'), 'reading')],
        ];
    }

    /**
     * The signed-in user's car from the route.
     */
    public function vehicle(): Vehicle
    {
        return $this->vehicle ??= $this->user()->vehicles()->findOrFail((int) $this->route('vehicle'));
    }
}
