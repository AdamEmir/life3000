<?php

namespace App\Modules\Reminders\Http\Requests;

use App\Modules\Reminders\Data\ReminderChoice;
use App\Modules\Reminders\Enums\ReminderKind;
use App\Modules\Reminders\Services\ReminderRegistry;
use Closure;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Validates the reminder choices: an on/off flag per registered type and, for nudges, a quarter-hour time.
 */
class UpdateReminderPreferencesRequest extends FormRequest
{
    /**
     * Any authenticated user may change their own reminders.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Rules per registered type; types the registry does not know are not validated and ignored on save.
     *
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        $rules = [];

        foreach (app(ReminderRegistry::class)->all() as $source) {
            $type = $source->type();
            $rules["types.{$type}.enabled"] = ['required', 'boolean'];

            if ($source->kind() === ReminderKind::Nudge) {
                $rules["types.{$type}.time"] = [
                    'bail',
                    'nullable',
                    "required_if_accepted:types.{$type}.enabled",
                    'date_format:H:i',
                    $this->quarterHour(),
                ];
            }
        }

        return $rules;
    }

    /**
     * Readable field names: the source label for the switch, "time" for the time.
     *
     * @return array<string, string>
     */
    public function attributes(): array
    {
        $attributes = [];

        foreach (app(ReminderRegistry::class)->all() as $source) {
            $attributes["types.{$source->type()}.enabled"] = $source->label();
            $attributes["types.{$source->type()}.time"] = __('time');
        }

        return $attributes;
    }

    /**
     * The choices to save, keyed by registered type: enabled as a bool, time as given or null.
     *
     * @return array<string, ReminderChoice>
     */
    public function choices(): array
    {
        $choices = [];

        foreach (app(ReminderRegistry::class)->all() as $source) {
            $type = $source->type();

            $choices[$type] = new ReminderChoice(
                $this->boolean("types.{$type}.enabled"),
                $this->input("types.{$type}.time") ?: null,
            );
        }

        return $choices;
    }

    /**
     * Minutes must be 00, 15, 30 or 45.
     */
    private function quarterHour(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            if (! is_string($value) || ! in_array(substr($value, 3, 2), ['00', '15', '30', '45'], true)) {
                $fail(__('Choose a time on the quarter hour (:00, :15, :30 or :45).'));
            }
        };
    }
}
