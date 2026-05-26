<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\PrescriptionStatusEnum;
use App\Models\Prescription;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Prescription>
 */
class PrescriptionFactory extends Factory
{
    protected $model = Prescription::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'original_filename' => 'guia-tratamento.pdf',
            'path' => 'prescriptions/'.fake()->uuid().'.pdf',
            'mime' => 'application/pdf',
            'status' => PrescriptionStatusEnum::Pending->value,
            'parsed_json' => null,
            'error' => null,
        ];
    }
}
