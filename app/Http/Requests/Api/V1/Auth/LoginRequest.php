<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\Auth;

use Illuminate\Foundation\Http\FormRequest;

class LoginRequest extends FormRequest
{
    public const string EMAIL = 'email';

    public const string PASSWORD = 'password';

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
            self::EMAIL => ['required', 'string', 'email'],
            self::PASSWORD => ['required', 'string'],
        ];
    }
}
