<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\Subscriptions;

use Illuminate\Foundation\Http\FormRequest;

class AppStoreNotificationRequest extends FormRequest
{
    public const string SIGNED_PAYLOAD = 'signedPayload';

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        // Apple posts the notification as { "signedPayload": "<JWS>" }.
        return [
            self::SIGNED_PAYLOAD => ['required', 'string'],
        ];
    }
}
