<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\Concerns;

use App\Enums\MedicationCategoryEnum;
use Illuminate\Validation\Rule;

/**
 * Shared field names and validation rules for the medication write requests so
 * Store and Update stay in lockstep. `source` is intentionally absent — it is
 * server-controlled (forced to 'manual' on create) so a client can't spoof a
 * 'prescription'-origin record through this endpoint.
 */
trait InteractsWithMedicationInput
{
    public const string NAME = 'name';

    public const string CATEGORY = 'category';

    public const string DCI = 'dci';

    public const string DOSE = 'dose';

    public const string FORM = 'form';

    public const string POSOLOGY = 'posology';

    public const string STARTED_ON = 'started_on';

    public const string ENDED_ON = 'ended_on';

    public const string ACTIVE = 'active';

    public const string NOTES = 'notes';

    /**
     * @return array<string, array<int, mixed>>
     */
    protected function medicationRules(): array
    {
        return [
            self::NAME => ['required', 'string', 'max:255'],
            self::CATEGORY => ['required', Rule::enum(MedicationCategoryEnum::class)],
            self::DCI => ['nullable', 'string', 'max:255'],
            self::DOSE => ['nullable', 'string', 'max:255'],
            self::FORM => ['nullable', 'string', 'max:255'],
            self::POSOLOGY => ['nullable', 'string', 'max:255'],
            self::STARTED_ON => ['nullable', 'date'],
            self::ENDED_ON => ['nullable', 'date', 'after_or_equal:'.self::STARTED_ON],
            self::ACTIVE => ['sometimes', 'boolean'],
            self::NOTES => ['nullable', 'string', 'max:1000'],
        ];
    }
}
