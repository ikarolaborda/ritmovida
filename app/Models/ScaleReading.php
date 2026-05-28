<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\ScaleSourceEnum;
use Database\Factories\ScaleReadingFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[Fillable([
    'user_id',
    'external_uuid',
    'measured_at',
    'weight_g',
    'impedance_ohm',
    'stabilized',
    'source',
    'device_address',
    'raw_payload',
])]
class ScaleReading extends Model
{
    /** @use HasFactory<ScaleReadingFactory> */
    use HasFactory;

    /**
     * @return array<string, string|class-string>
     */
    protected function casts(): array
    {
        return [
            'measured_at' => 'datetime',
            'weight_g' => 'integer',
            'impedance_ohm' => 'integer',
            'stabilized' => 'boolean',
            'source' => ScaleSourceEnum::class,
            'raw_payload' => 'array',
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
     * @return HasOne<BodyComposition, $this>
     */
    public function bodyComposition(): HasOne
    {
        return $this->hasOne(BodyComposition::class);
    }

    public function weightInKg(): float
    {
        return round($this->weight_g / 1000, 2);
    }
}
