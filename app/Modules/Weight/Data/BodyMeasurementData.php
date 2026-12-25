<?php

namespace App\Modules\Weight\Data;

use App\Modules\Weight\Models\BodyMeasurement;

/**
 * One day's measurements, as listed on the measurements page.
 */
final readonly class BodyMeasurementData
{
    /**
     * @param  int  $id  Row id (used for edit and delete)
     * @param  string  $measuredOn  Y-m-d
     * @param  float|null  $waistCm  Waist in cm, if measured
     * @param  float|null  $hipCm  Hip in cm, if measured
     * @param  float|null  $chestCm  Chest in cm, if measured
     * @param  float|null  $armCm  Arm in cm, if measured
     * @param  float|null  $neckCm  Neck in cm, if measured
     * @param  float|null  $thighCm  Thigh in cm, if measured
     * @param  string|null  $note  Free text note, if any
     */
    public function __construct(
        public int $id,
        public string $measuredOn,
        public ?float $waistCm,
        public ?float $hipCm,
        public ?float $chestCm,
        public ?float $armCm,
        public ?float $neckCm,
        public ?float $thighCm,
        public ?string $note,
    ) {}

    /**
     * Build from a stored row.
     */
    public static function fromModel(BodyMeasurement $row): self
    {
        $cm = fn (?string $v): ?float => $v === null ? null : (float) $v;

        return new self(
            $row->id,
            $row->measured_on->toDateString(),
            $cm($row->waist_cm),
            $cm($row->hip_cm),
            $cm($row->chest_cm),
            $cm($row->arm_cm),
            $cm($row->neck_cm),
            $cm($row->thigh_cm),
            $row->note,
        );
    }
}
