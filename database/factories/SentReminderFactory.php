<?php

namespace Database\Factories;

use App\Models\User;
use App\Modules\Reminders\Models\SentReminder;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SentReminder>
 */
class SentReminderFactory extends Factory
{
    /**
     * Default state: a reminder of the test source type (Tests\Support\FakeReminderSource) claimed now.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'type' => 'fake',
            'subject' => 'thing:'.fake()->unique()->numberBetween(1, 1_000_000),
            'due_key' => 'k1',
        ];
    }
}
