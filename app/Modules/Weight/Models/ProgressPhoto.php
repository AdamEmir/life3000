<?php

namespace App\Modules\Weight\Models;

use App\Models\User;
use App\Modules\Weight\Enums\PhotoPose;
use App\Modules\Weight\Services\ProgressPhotoStore;
use Carbon\CarbonImmutable;
use Database\Factories\ProgressPhotoFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A progress photo: one per user, day and pose. The files are encrypted on the private disk and only ever served
 * through ProgressPhotoImageController; the paths never leave the server.
 *
 * @property int $id
 * @property int $user_id
 * @property CarbonImmutable $taken_on Local date the photo was taken
 * @property PhotoPose $pose
 * @property string $path Encrypted full-size file, relative to the private disk
 * @property string $thumb_path Encrypted thumbnail
 * @property int $width Stored full-size width in pixels
 * @property int $height Stored full-size height in pixels
 */
#[Fillable(['taken_on', 'pose', 'path', 'thumb_path', 'width', 'height'])]
#[Hidden(['path', 'thumb_path'])]
#[UseFactory(ProgressPhotoFactory::class)]
class ProgressPhoto extends Model
{
    /** @use HasFactory<ProgressPhotoFactory> */
    use HasFactory;

    /**
     * Remove the files whenever a row goes (single delete, delete all, retake).
     */
    protected static function booted(): void
    {
        static::deleted(fn (ProgressPhoto $photo) => app(ProgressPhotoStore::class)->delete($photo->path, $photo->thumb_path));
    }

    /**
     * Attribute casts.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'taken_on' => 'immutable_date:Y-m-d',
            'pose' => PhotoPose::class,
        ];
    }

    /**
     * The user who owns the photo.
     *
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
