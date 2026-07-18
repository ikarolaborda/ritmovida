<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\ActivityLevelEnum;
use App\Enums\DiabetesTypeEnum;
use App\Enums\SexEnum;
use Database\Factories\ProfileFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'user_id',
    'sex',
    'dob',
    'height_cm',
    'activity_level',
    'is_diabetic',
    'diabetes_type',
    'target_weight_g',
    'target_calories_kcal',
    'timezone',
])]
class Profile extends Model
{
    /** @use HasFactory<ProfileFactory> */
    use HasFactory;

    /**
     * @return array<string, string|class-string>
     */
    protected function casts(): array
    {
        return [
            'sex' => SexEnum::class,
            'dob' => 'date',
            'height_cm' => 'decimal:2',
            'activity_level' => ActivityLevelEnum::class,
            'is_diabetic' => 'boolean',
            'diabetes_type' => DiabetesTypeEnum::class,
            'target_weight_g' => 'integer',
            'target_calories_kcal' => 'integer',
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
