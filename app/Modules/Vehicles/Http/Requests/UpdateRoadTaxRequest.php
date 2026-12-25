<?php

namespace App\Modules\Vehicles\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Validates a renewed road tax date from the car page.
 */
class UpdateRoadTaxRequest extends FormRequest
{
    /**
     * Any authenticated user may renew their own car's road tax; ownership is checked by the controller's relation lookup.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * The date is required here (the car form may leave it blank).
     *
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return ['road_tax_expires_on' => ['required', ...UpdateVehicleRequest::roadTaxDateRules($this->user())]];
    }

    /**
     * Plain messages for the date, in the user's language.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            ...UpdateVehicleRequest::roadTaxDateMessages(),
            'road_tax_expires_on.required' => __('Enter the new expiry date.'),
        ];
    }
}
