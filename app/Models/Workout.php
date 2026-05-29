<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\WorkoutSourceEnum;
use Database\Factories\WorkoutFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'user_id',
    'client_generated_uuid',
    'source',
    'started_at',
    'ended_at',
    'perceived_exertion',
    'calories_kcal',
    'bodyweight_g_used',
    'notes',
])]
class Workout extends Model
{
    /** @use HasFactory<WorkoutFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'source' => WorkoutSourceEnum::class,
            'started_at' => 'datetime',
            'ended_at' => 'datetime',
            'perceived_exertion' => 'integer',
            'calories_kcal' => 'integer',
            'bodyweight_g_used' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return HasMany<WorkoutSet, $this>
     */
    public function sets(): HasMany
    {
        return $this->hasMany(WorkoutSet::class);
    }
}
