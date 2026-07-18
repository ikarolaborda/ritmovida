<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\GlucoseMeasurementContextEnum;
use App\Enums\GlucosePeriodEnum;
use Database\Factories\BloodGlucoseReadingFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BloodGlucoseReading extends Model
{
    /** @use HasFactory<BloodGlucoseReadingFactory> */
    use HasFactory;

    protected $fillable = [
        'user_id',
        'measured_at',
        'recorded_date',
        'period',
        'measurement_context',
        'value_mg_dl',
        'source',
        'notes',
    ];

    /**
     * @return array<string, string|class-string>
     */
    protected function casts(): array
    {
        return [
            'measured_at' => 'immutable_datetime',
            'recorded_date' => 'immutable_date',
            'period' => GlucosePeriodEnum::class,
            'measurement_context' => GlucoseMeasurementContextEnum::class,
            'value_mg_dl' => 'integer',
        ];
    }

    public function valueInMillimolesPerLiter(): float
    {
        return round($this->value_mg_dl / 18.0182, 1);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
