<?php

namespace App\Modules\Nutrition\Http\Requests;

use App\Modules\Nutrition\Models\SavedFood;
use App\Support\NumberInput;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Validates a saved food ("My foods"), for saving and for editing.
 */
class SaveSavedFoodRequest extends FormRequest
{
    private ?SavedFood $food = null;

    /**
     * Any authenticated user may keep their own foods.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Collapse spaces in the name, read "1,200" kcal and "0,5" or "1,250.5" decimals.
     */
    protected function prepareForValidation(): void
    {
        $clean = [];

        if (is_string($this->input('name'))) {
            $clean['name'] = trim((string) preg_replace('/\s+/u', ' ', $this->input('name')));
        }

        if (is_string($this->input('kcal'))) {
            $clean['kcal'] = NumberInput::integer($this->input('kcal'));
        }

        foreach (['serving_quantity', 'protein_g', 'carbs_g', 'fat_g'] as $field) {
            if (is_string($this->input($field))) {
                $clean[$field] = NumberInput::decimal($this->input($field));
            }
        }

        $this->merge($clean);
    }

    /**
     * Rules; when editing, the food is looked up through the user first, so another user's is a 404.
     *
     * Kcal and macros are for one serving; blank macros are saved as 0.
     *
     * @return array<string, list<string|ValidationRule>>
     */
    public function rules(): array
    {
        return [
            'name' => [
                'required', 'string', 'max:120',
                Rule::unique('saved_foods', 'name')
                    ->where('user_id', $this->user()->id)
                    ->ignore($this->food()?->id),
            ],
            'serving_quantity' => ['required', 'numeric', 'between:0.01,10000'],
            'serving_unit' => ['nullable', 'string', 'max:20'],
            'kcal' => ['required', 'integer', 'between:0,5000'],
            'protein_g' => ['nullable', 'numeric', 'between:0,1000'],
            'carbs_g' => ['nullable', 'numeric', 'between:0,1000'],
            'fat_g' => ['nullable', 'numeric', 'between:0,1000'],
        ];
    }

    /**
     * The duplicate-name message lives here, not in the global table, which service types share.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['name.unique' => __('You already have a food with this name.')];
    }

    /**
     * The signed-in user's saved food from the route (null when saving a new one).
     */
    public function food(): ?SavedFood
    {
        $id = $this->route('savedFood');

        return $id === null ? null : $this->food ??= $this->user()->savedFoods()->findOrFail((int) $id);
    }

    /**
     * The validated values as model attributes; blank macros are 0, a blank unit is null.
     *
     * @return array<string, mixed>
     */
    public function attributesToSave(): array
    {
        return [
            'name' => $this->string('name')->toString(),
            'serving_quantity' => $this->string('serving_quantity')->toString(),
            'serving_unit' => $this->filled('serving_unit') ? $this->string('serving_unit')->toString() : null,
            'kcal' => $this->integer('kcal'),
            'protein_g' => $this->filled('protein_g') ? $this->string('protein_g')->toString() : '0',
            'carbs_g' => $this->filled('carbs_g') ? $this->string('carbs_g')->toString() : '0',
            'fat_g' => $this->filled('fat_g') ? $this->string('fat_g')->toString() : '0',
        ];
    }
}
