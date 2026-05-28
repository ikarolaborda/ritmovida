<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\Auth;

use Illuminate\Foundation\Http\FormRequest;

class AppleAuthRequest extends FormRequest
{
    public const string IDENTITY_TOKEN = 'identity_token';

    public const string NONCE = 'nonce';

    public const string NAME = 'name';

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
            self::IDENTITY_TOKEN => ['required', 'string'],
            self::NONCE => ['required', 'string'],
            self::NAME => ['nullable', 'string', 'max:255'],
        ];
    }
}
