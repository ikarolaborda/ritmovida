<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\MoodEnum;
use Database\Factories\DailyLogFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'user_id',
    'logged_on',
    'water_ml',
    'sleep_minutes',
    'steps',
    'active_energy_kcal',
    'mood',
    'notes',
])]
class DailyLog extends Model
{
    /** @use HasFactory<DailyLogFactory> */
    use HasFactory;

    /**
     * @return array<string, string|class-string>
     */
    protected function casts(): array
    {
        return [
            'logged_on' => 'date',
            'water_ml' => 'integer',
            'sleep_minutes' => 'integer',
            'steps' => 'integer',
            'active_energy_kcal' => 'integer',
            'mood' => MoodEnum::class,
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
