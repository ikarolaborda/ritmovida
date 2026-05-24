<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\GoalPeriodEnum;
use App\Enums\GoalStatusEnum;
use App\Enums\GoalTypeEnum;
use Database\Factories\GoalFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'user_id',
    'type',
    'target_value',
    'period',
    'starts_on',
    'ends_on',
    'status',
])]
class Goal extends Model
{
    /** @use HasFactory<GoalFactory> */
    use HasFactory;

    /**
     * @return array<string, string|class-string>
     */
    protected function casts(): array
    {
        return [
            'type' => GoalTypeEnum::class,
            'period' => GoalPeriodEnum::class,
            'status' => GoalStatusEnum::class,
            'starts_on' => 'date',
            'ends_on' => 'date',
            'target_value' => 'decimal:2',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
