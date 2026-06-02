<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\AiFeatureEnum;
use Database\Factories\AiUsageFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One metered AI call. Deliberately a dedicated event table, not derived from meals/workouts/coach
 * rows — those are product data the user can edit, delete, or retry, which must not move the meter.
 */
#[Fillable([
    'user_id',
    'feature',
    'usage_period',
    'used_at',
    'request_fingerprint',
])]
class AiUsage extends Model
{
    /** @use HasFactory<AiUsageFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'feature' => AiFeatureEnum::class,
            'used_at' => 'datetime',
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
