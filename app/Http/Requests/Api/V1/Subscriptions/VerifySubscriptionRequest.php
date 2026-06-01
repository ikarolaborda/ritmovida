<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\Subscriptions;

use Illuminate\Foundation\Http\FormRequest;

class VerifySubscriptionRequest extends FormRequest
{
    public const string SIGNED_TRANSACTION = 'signed_transaction';

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            self::SIGNED_TRANSACTION => ['required', 'string'],
        ];
    }
}
