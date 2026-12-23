<?php

namespace App\Modules\Vehicles\Http\Requests;

use App\Modules\Llm\Services\LlmDrafts;
use App\Modules\Vehicles\Models\Vehicle;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Validates the photo of a service receipt sent for an AI scan (JPEG, PNG or WebP, up to 5 MB).
 */
class ScanReceiptRequest extends FormRequest
{
    private ?Vehicle $vehicle = null;

    /**
     * Only offered while an AI provider is configured.
     */
    public function authorize(): bool
    {
        return app(LlmDrafts::class)->available();
    }

    /**
     * Without a provider the endpoint does not exist: 404, before any validation.
     */
    protected function failedAuthorization(): never
    {
        abort(404);
    }

    /**
     * The car is looked up through the user first, so another user's car is a 404 before validation.
     */
    protected function prepareForValidation(): void
    {
        $this->vehicle();
    }

    /**
     * @return array<string, list<string|ValidationRule>>
     */
    public function rules(): array
    {
        return ['photo' => ['required', 'file', 'mimetypes:image/jpeg,image/png,image/webp', 'max:5120']];
    }

    /**
     * The signed-in user's car from the route.
     */
    public function vehicle(): Vehicle
    {
        return $this->vehicle ??= $this->user()->vehicles()->findOrFail((int) $this->route('vehicle'));
    }
}
