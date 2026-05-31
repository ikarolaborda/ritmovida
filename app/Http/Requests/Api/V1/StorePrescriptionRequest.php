<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;

class StorePrescriptionRequest extends FormRequest
{
    public const FILE = 'file';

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
            self::FILE => [
                'required',
                'file',
                'mimes:pdf,jpg,jpeg,png',
                'max:8192',
            ],
        ];
    }
}
