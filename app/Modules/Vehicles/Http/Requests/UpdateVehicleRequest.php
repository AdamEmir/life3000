<?php

namespace App\Modules\Vehicles\Http\Requests;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Validates a car's name and details.
 */
class UpdateVehicleRequest extends FormRequest
{
    /**
     * Any authenticated user may manage their own cars; ownership is checked by the controller's relation lookup.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Plates are stored upper case with single spaces ("wxy  1234 " → "WXY 1234"); a blank plate is null.
     */
    protected function prepareForValidation(): void
    {
        $plate = $this->input('plate');
        if (is_string($plate)) {
            $plate = mb_strtoupper(trim((string) preg_replace('/\s+/u', ' ', $plate)));
            $this->merge(['plate' => $plate === '' ? null : $plate]);
        }
    }

    /**
     * Rules; the newest allowed year is next year in the user's own calendar.
     *
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:60'],
            'make' => ['nullable', 'string', 'max:40'],
            'model' => ['nullable', 'string', 'max:40'],
            'year' => ['nullable', 'integer', 'between:1950,'.($this->user()->today()->year + 1)],
            'plate' => ['nullable', 'string', 'max:15'],
            'road_tax_expires_on' => ['nullable', ...self::roadTaxDateRules($this->user())],
        ];
    }

    /**
     * A road tax date is Y-m-d within two years either side of the user's today.
     *
     * @return list<string>
     */
    public static function roadTaxDateRules(User $user): array
    {
        $today = $user->today();

        return [
            'date_format:Y-m-d',
            'after_or_equal:'.$today->subYears(2)->toDateString(),
            'before_or_equal:'.$today->addYears(2)->toDateString(),
        ];
    }
}
