<?php

namespace App\Modules\Reminders\Http\Requests;

use App\Modules\Reminders\Data\QuietHoursData;
use App\Modules\Reminders\Rules\QuarterHour;
use App\Modules\Reminders\Services\ReminderWindow;
use Closure;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Validates quiet hours: an on/off flag and, when on, a start and end on the quarter hour that differ and span at most
 * config('reminders.quiet_max_minutes').
 */
class UpdateQuietHoursRequest extends FormRequest
{
    /**
     * Any authenticated user may change their own quiet hours.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        $time = ['bail', 'nullable', 'required_if_accepted:enabled', 'date_format:H:i', new QuarterHour];

        return [
            'enabled' => ['required', 'boolean'],
            'from' => $time,
            'until' => [...$time, $this->differsFromStart(...), $this->shortEnough(...)],
        ];
    }

    /**
     * Readable messages for the time fields.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'from.required_if_accepted' => __('Choose a start time.'),
            'until.required_if_accepted' => __('Choose an end time.'),
            'from.date_format' => __('Choose a valid time.'),
            'until.date_format' => __('Choose a valid time.'),
        ];
    }

    /**
     * The quiet hours to save: both times when enabled, otherwise both null.
     */
    public function quietHours(): QuietHoursData
    {
        if (! $this->boolean('enabled')) {
            return new QuietHoursData(null, null);
        }

        return new QuietHoursData($this->string('from')->value(), $this->string('until')->value());
    }

    /**
     * Equal start and end would silence the whole day; compared as minutes so '22:00' equals '22:00:00'.
     */
    private function differsFromStart(string $attribute, mixed $value, Closure $fail): void
    {
        if ($this->boolean('enabled') && $this->bothTimes() && $this->minute($this->input('from')) === $this->minute($value)) {
            $fail(__('Pick different start and end times.'));
        }
    }

    /**
     * The span may not exceed config('reminders.quiet_max_minutes').
     */
    private function shortEnough(string $attribute, mixed $value, Closure $fail): void
    {
        if ($this->boolean('enabled') && $this->bothTimes()
            && ReminderWindow::span($this->input('from'), $value) > (int) config('reminders.quiet_max_minutes')) {
            $fail(__('Quiet hours can be at most 20 hours, so reminders still have time to reach you.'));
        }
    }

    /**
     * Whether both fields hold well-formed times (an invalid start is reported on its own field).
     */
    private function bothTimes(): bool
    {
        return $this->validTime($this->input('from')) && $this->validTime($this->input('until'));
    }

    private function validTime(mixed $value): bool
    {
        return is_string($value) && preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $value) === 1;
    }

    private function minute(string $time): int
    {
        return (int) substr($time, 0, 2) * 60 + (int) substr($time, 3, 2);
    }
}
