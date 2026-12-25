<?php

namespace App\Modules\Weight\Models;

use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Factories\BodyMeasurementFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Tape measurements for one user on one day; each site is optional.
 *
 * @property int $id
 * @property int $user_id
 * @property CarbonImmutable $measured_on Local date of the measurement
 * @property string|null $waist_cm decimal(4,1), e.g. "84.5"
 * @property string|null $hip_cm
 * @property string|null $chest_cm
 * @property string|null $arm_cm
 * @property string|null $neck_cm
 * @property string|null $thigh_cm
 * @property string|null $note
 */
#[Fillable(['measured_on', 'waist_cm', 'hip_cm', 'chest_cm', 'arm_cm', 'neck_cm', 'thigh_cm', 'note'])]
#[UseFactory(BodyMeasurementFactory::class)]
class BodyMeasurement extends Model
{
    /** @use HasFactory<BodyMeasurementFactory> */
    use HasFactory;

    /**
     * Attribute casts.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'measured_on' => 'immutable_date:Y-m-d',
            'waist_cm' => 'decimal:1',
            'hip_cm' => 'decimal:1',
            'chest_cm' => 'decimal:1',
            'arm_cm' => 'decimal:1',
            'neck_cm' => 'decimal:1',
            'thigh_cm' => 'decimal:1',
        ];
    }

    /**
     * The user who owns these measurements.
     *
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
