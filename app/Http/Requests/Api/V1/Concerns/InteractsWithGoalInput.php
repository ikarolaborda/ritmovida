<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\Concerns;

use App\Enums\GoalPeriodEnum;
use App\Enums\GoalStatusEnum;
use App\Enums\GoalTypeEnum;
use App\Models\Goal;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Validation\Rule;

/**
 * Shared field names, validation rules, and the one-active-goal-per-type guard
 * for the goal write requests, so Store and Update stay in lockstep.
 */
trait InteractsWithGoalInput
{
    public const string TYPE = 'type';

    public const string TARGET_VALUE = 'target_value';

    public const string PERIOD = 'period';

    public const string STARTS_ON = 'starts_on';

    public const string ENDS_ON = 'ends_on';

    public const string STATUS = 'status';

    /**
     * @return array<string, array<int, mixed>>
     */
    protected function goalRules(): array
    {
        return [
            self::TYPE => ['required', Rule::enum(GoalTypeEnum::class)],
            self::TARGET_VALUE => ['required', 'numeric', 'gt:0', 'max:1000000'],
            self::PERIOD => ['required', Rule::enum(GoalPeriodEnum::class)],
            self::STARTS_ON => ['required', 'date'],
            self::ENDS_ON => ['nullable', 'date', 'after_or_equal:'.self::STARTS_ON],
            self::STATUS => ['required', Rule::enum(GoalStatusEnum::class)],
        ];
    }

    /**
     * One active goal per type keeps progress and the coach unambiguous. Mirrors
     * the web component's guard. `$ignoreId` excludes the goal being updated.
     */
    protected function enforceSingleActiveGoal(Validator $validator, ?int $ignoreId = null): void
    {
        $validator->after(function (Validator $validator) use ($ignoreId): void {
            if ($this->input(self::STATUS) !== GoalStatusEnum::Active->value) {
                return;
            }

            $clash = Goal::query()
                ->where('user_id', $this->user()->id)
                ->where('type', $this->input(self::TYPE))
                ->where('status', GoalStatusEnum::Active->value)
                ->when($ignoreId !== null, fn ($query) => $query->whereKeyNot($ignoreId))
                ->exists();

            if ($clash) {
                $validator->errors()->add(self::TYPE, __('You already have an active goal of this type.'));
            }
        });
    }
}
