<?php

namespace App\Modules\Reminders\Services;

use App\Models\User;
use App\Modules\Reminders\Data\ReminderChoice;
use App\Modules\Reminders\Enums\ReminderKind;
use App\Modules\Reminders\Models\ReminderPreference;
use Illuminate\Support\Facades\DB;

/**
 * Reads and saves a user's reminder choices, falling back to each source's defaults.
 */
class ReminderPreferences
{
    public function __construct(private readonly ReminderRegistry $registry) {}

    /**
     * The effective choice per registered type: the saved row (its time, or the source default when it has none),
     * or the source defaults without a row. Uses the loaded reminderPreferences relation when present.
     *
     * @return array<string, ReminderChoice>
     */
    public function resolve(User $user): array
    {
        $rows = ($user->relationLoaded('reminderPreferences')
            ? $user->reminderPreferences
            : $user->reminderPreferences()->get()
        )->keyBy('type');

        $choices = [];

        foreach ($this->registry->all() as $source) {
            /** @var ReminderPreference|null $row */
            $row = $rows->get($source->type());

            $choices[$source->type()] = $row === null
                ? new ReminderChoice($source->defaultEnabled(), $source->defaultTime())
                : new ReminderChoice($row->enabled, $row->local_time ?? $source->defaultTime());
        }

        return $choices;
    }

    /**
     * Save choices for registered types (others are ignored) in one transaction. Events never store a time.
     *
     * @param  array<string, array{enabled: bool, time: ?string}>  $choices
     */
    public function save(User $user, array $choices): void
    {
        DB::transaction(function () use ($user, $choices) {
            foreach ($choices as $type => $choice) {
                $source = $this->registry->find($type);

                if ($source === null) {
                    continue;
                }

                $user->reminderPreferences()->updateOrCreate(['type' => $type], [
                    'enabled' => $choice['enabled'],
                    'local_time' => $source->kind() === ReminderKind::Nudge ? $choice['time'] : null,
                ]);
            }
        });

        $user->unsetRelation('reminderPreferences');
    }
}
