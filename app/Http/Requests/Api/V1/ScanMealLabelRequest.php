<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;

class ScanMealLabelRequest extends FormRequest
{
    public const string IMAGE = 'image';

    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * HEIC is intentionally excluded: the mobile client transcodes to JPEG
     * before upload, so only widely-decodable formats reach the model.
     *
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            self::IMAGE => [
                'required',
                'image',
                'mimes:jpeg,jpg,png,webp',
                'max:10240',
            ],
        ];
    }
}
