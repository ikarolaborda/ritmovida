<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\BodyCompositionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'user_id',
    'scale_reading_id',
    'body_fat_pct',
    'visceral_fat',
    'water_pct',
    'protein_pct',
    'muscle_mass_g',
    'fat_free_mass_g',
    'ffmi',
    'ffmi_normalized',
    'bone_mass_g',
    'bmr_kcal',
    'metabolic_age',
    'bmi',
    'ideal_weight_g',
    'body_type',
    'body_score',
])]
class BodyComposition extends Model
{
    /** @use HasFactory<BodyCompositionFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'body_fat_pct' => 'decimal:2',
            'visceral_fat' => 'decimal:1',
            'water_pct' => 'decimal:2',
            'protein_pct' => 'decimal:2',
            'muscle_mass_g' => 'integer',
            'fat_free_mass_g' => 'integer',
            'ffmi' => 'decimal:1',
            'ffmi_normalized' => 'decimal:1',
            'bone_mass_g' => 'integer',
            'bmr_kcal' => 'integer',
            'metabolic_age' => 'integer',
            'bmi' => 'decimal:1',
            'ideal_weight_g' => 'integer',
            'body_score' => 'integer',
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
     * @return BelongsTo<ScaleReading, $this>
     */
    public function scaleReading(): BelongsTo
    {
        return $this->belongsTo(ScaleReading::class);
    }
}
