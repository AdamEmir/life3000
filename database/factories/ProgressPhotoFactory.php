<?php

namespace Database\Factories;

use App\Models\User;
use App\Modules\Weight\Enums\PhotoPose;
use App\Modules\Weight\Models\ProgressPhoto;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<ProgressPhoto>
 */
class ProgressPhotoFactory extends Factory
{
    /**
     * Default state: a row with made-up paths (no files are written).
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'taken_on' => fake()->dateTimeBetween('-1 year', 'now')->format('Y-m-d'),
            'pose' => PhotoPose::Front,
            'path' => 'users/0/progress/'.Str::uuid().'.enc',
            'thumb_path' => 'users/0/progress/'.Str::uuid().'.enc',
            'width' => 1200,
            'height' => 1600,
        ];
    }
}
