<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\VitalKindEnum;
use Database\Factories\VitalReadingFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'user_id',
    'measured_at',
    'kind',
    'primary_value',
    'secondary_value',
    'unit',
    'source',
    'external_uuid',
    'raw',
])]
class VitalReading extends Model
{
    /** @use HasFactory<VitalReadingFactory> */
    use HasFactory;

    /**
     * @return array<string, string|class-string>
     */
    protected function casts(): array
    {
        return [
            'measured_at' => 'datetime',
            'kind' => VitalKindEnum::class,
            'primary_value' => 'integer',
            'secondary_value' => 'integer',
            'raw' => 'array',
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
