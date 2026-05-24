<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1;

use App\Enums\ScaleSourceEnum;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreScaleReadingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * @return array<string, array<int, mixed>|string>
     */
    public function rules(): array
    {
        return [
            'raw_hex' => ['required_without:weight_g', 'nullable', 'string', 'regex:/^[0-9a-fA-F]+$/', 'size:26'],
            'weight_g' => ['required_without:raw_hex', 'nullable', 'integer', 'between:10000,400000'],
            'impedance_ohm' => ['nullable', 'integer', 'between:100,2000'],
            'stabilized' => ['nullable', 'boolean'],
            'measured_at' => ['nullable', 'date'],
            'source' => ['nullable', 'string', Rule::enum(ScaleSourceEnum::class)],
            'device_address' => ['nullable', 'string', 'max:64'],
        ];
    }
}
