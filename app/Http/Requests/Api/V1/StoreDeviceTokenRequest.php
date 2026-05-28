<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreDeviceTokenRequest extends FormRequest
{
    public const string TOKEN = 'token';

    public const string PLATFORM = 'platform';

    public const string ENVIRONMENT = 'environment';

    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            self::TOKEN => ['required', 'string', 'max:512'],
            self::PLATFORM => ['nullable', Rule::in(['ios'])],
            self::ENVIRONMENT => ['nullable', Rule::in(['sandbox', 'production'])],
        ];
    }
}
