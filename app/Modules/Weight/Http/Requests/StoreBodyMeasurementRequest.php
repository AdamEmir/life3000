<?php

namespace App\Modules\Weight\Http\Requests;

use App\Concerns\NormalisesDecimalComma;
use App\Modules\Weight\Enums\MeasurementSite;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * Validates a new (or same-day merged) set of body measurements.
 */
class StoreBodyMeasurementRequest extends FormRequest
{
    use NormalisesDecimalComma;

    /**
     * Any authenticated user may log their own measurements.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Accept a decimal comma ("84,5") and treat blank sites as null.
     */
    protected function prepareForValidation(): void
    {
        $this->normaliseDecimalComma($this->siteColumns());
    }

    /**
     * Rules; "not in the future" is judged against the user's own today.
     *
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        $rules = [
            'measured_on' => ['required', 'date', 'before_or_equal:'.$this->user()->today()->toDateString()],
            'note' => ['nullable', 'string', 'max:255'],
        ];

        foreach (MeasurementSite::cases() as $site) {
            $rules[$site->column()] = ['nullable', 'numeric', 'decimal:0,1', 'between:'.$site->min().','.$site->max()];
        }

        return $rules;
    }

    /**
     * At least one site must be filled in.
     *
     * @return list<callable>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                $filled = collect($this->siteColumns())->contains(fn (string $c) => $this->input($c) !== null && $this->input($c) !== '');

                if (! $filled) {
                    $validator->errors()->add('waist_cm', __('Enter at least one measurement.'));
                }
            },
        ];
    }

    /**
     * The six measurement columns.
     *
     * @return list<string>
     */
    protected function siteColumns(): array
    {
        return array_map(fn (MeasurementSite $s) => $s->column(), MeasurementSite::cases());
    }
}
