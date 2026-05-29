<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1;

use App\Http\Requests\Api\V1\Concerns\InteractsWithGoalInput;
use App\Models\Goal;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;

class UpdateGoalRequest extends FormRequest
{
    use InteractsWithGoalInput;

    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return $this->goalRules();
    }

    public function withValidator(Validator $validator): void
    {
        $goal = $this->route('goal');

        $this->enforceSingleActiveGoal($validator, $goal instanceof Goal ? $goal->getKey() : null);
    }
}
