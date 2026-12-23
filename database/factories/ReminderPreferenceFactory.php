<?php

namespace Database\Factories;

use App\Models\User;
use App\Modules\Reminders\Models\ReminderPreference;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ReminderPreference>
 */
class ReminderPreferenceFactory extends Factory
{
    /**
     * Default state: the test source type (Tests\Support\FakeReminderSource) switched on.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'type' => 'fake',
            'enabled' => true,
            'local_time' => null,
        ];
    }
}
