<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\MedicationCategoryEnum;
use Database\Factories\MedicationFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'user_id',
    'name',
    'category',
    'dci',
    'dose',
    'form',
    'posology',
    'started_on',
    'ended_on',
    'active',
    'notes',
    'source',
])]
class Medication extends Model
{
    /** @use HasFactory<MedicationFactory> */
    use HasFactory;

    /**
     * @return array<string, string|class-string>
     */
    protected function casts(): array
    {
        return [
            'category' => MedicationCategoryEnum::class,
            'started_on' => 'date',
            'ended_on' => 'date',
            'active' => 'boolean',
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
     * @param  Builder<Medication>  $query
     */
    public function scopeActive(Builder $query): void
    {
        $query->where('active', true);
    }
}
