<?php

namespace App\Modules\Reminders\Http\Requests;

use App\Modules\Reminders\Rules\PushServiceEndpoint;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;
use NotificationChannels\WebPush\PushSubscription;

/**
 * Validates a browser's push subscription (endpoint, keys, encoding) and the per-account device limit.
 */
class StorePushDeviceRequest extends FormRequest
{
    private const BASE64URL = '/^[A-Za-z0-9_-]+={0,2}$/';

    /**
     * Any authenticated user may register their own device.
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
        return [
            'endpoint' => ['required', 'string', 'max:'.PushSubscription::ENDPOINT_MAX_LENGTH, 'url:https', new PushServiceEndpoint],
            'keys.p256dh' => ['required', 'string', 'between:80,100', 'regex:'.self::BASE64URL],
            'keys.auth' => ['required', 'string', 'between:16,32', 'regex:'.self::BASE64URL],
            'content_encoding' => ['nullable', Rule::in(['aesgcm', 'aes128gcm'])],
        ];
    }

    /**
     * Refuse a new endpoint when the account already has the most devices allowed.
     *
     * @return list<callable>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $devices = $this->user()->pushSubscriptions();
            $max = (int) config('reminders.max_devices');

            if ($devices->count() >= $max && ! $devices->clone()->where('endpoint', $this->string('endpoint')->toString())->exists()) {
                $validator->errors()->add('endpoint', __('You can get notifications on up to :max devices. Remove one first.', ['max' => $max]));
            }
        }];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'endpoint' => __('device'),
            'keys.p256dh' => __('device key'),
            'keys.auth' => __('device key'),
            'content_encoding' => __('encoding'),
        ];
    }
}
