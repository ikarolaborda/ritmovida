<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\TherapySlotStatusEnum;
use Database\Factories\TherapySlotFactory;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'starts_at',
    'ends_at',
    'practitioner_timezone',
    'local_date',
    'status',
])]
class TherapySlot extends Model
{
    /** @use HasFactory<TherapySlotFactory> */
    use HasFactory;

    /**
     * @return array<string, string|class-string>
     */
    protected function casts(): array
    {
        return [
            'starts_at' => 'immutable_datetime',
            'ends_at' => 'immutable_datetime',
            'local_date' => 'immutable_date',
            'status' => TherapySlotStatusEnum::class,
        ];
    }

    /**
     * @return HasMany<TherapyBooking, $this>
     */
    public function bookings(): HasMany
    {
        return $this->hasMany(TherapyBooking::class);
    }

    /**
     * @param  Builder<$this>  $query
     */
    public function scopeBookable(Builder $query, DateTimeInterface $notBefore): void
    {
        $query->where('status', TherapySlotStatusEnum::Open)
            ->where('starts_at', '>=', $notBefore)
            ->orderBy('starts_at');
    }
}
