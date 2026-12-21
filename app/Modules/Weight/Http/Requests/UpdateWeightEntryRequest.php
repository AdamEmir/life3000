<?php

namespace App\Modules\Weight\Http\Requests;

use Illuminate\Validation\Rule;

/**
 * Validates an edit of an existing weight entry.
 *
 * Same rules as creating one, plus: the entry may not move onto a day that
 * already has another of the user's entries (422 on measured_on, not a 500
 * from the unique index).
 */
class UpdateWeightEntryRequest extends StoreWeightEntryRequest
{
    /**
     * Store rules plus a per-user uniqueness check ignoring the entry being edited.
     *
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        $rules = parent::rules();
        $rules['measured_on'][] = Rule::unique('weight_entries', 'measured_on')
            ->where('user_id', $this->user()->id)
            ->ignore((int) $this->route('entry'));

        return $rules;
    }
}
