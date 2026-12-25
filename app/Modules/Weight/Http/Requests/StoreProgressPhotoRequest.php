<?php

namespace App\Modules\Weight\Http\Requests;

use App\Modules\Weight\Enums\PhotoPose;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Validates a progress photo upload: a real JPEG/PNG/WebP (sniffed from the bytes), 300 to 4096 px a side, up to 5 MB.
 */
class StoreProgressPhotoRequest extends FormRequest
{
    /**
     * Any authenticated user may add their own photos.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Rules; "not in the future" is judged against the user's own today.
     *
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'taken_on' => ['required', 'date', 'before_or_equal:'.$this->user()->today()->toDateString()],
            'pose' => ['required', Rule::enum(PhotoPose::class)],
            'photo' => [
                'required', 'file', 'mimetypes:image/jpeg,image/png,image/webp', 'max:5120',
                'dimensions:min_width=300,min_height=300,max_width=4096,max_height=4096',
            ],
        ];
    }
}
