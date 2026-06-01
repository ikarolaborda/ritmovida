<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\CoachMemoryKindEnum;
use Database\Factories\CoachMemoryFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'user_id',
    'kind',
    'content',
    'content_hash',
    'salience',
    'source',
    'is_active',
    'last_recalled_at',
    'recall_count',
])]
class CoachMemory extends Model
{
    /** @use HasFactory<CoachMemoryFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'kind' => CoachMemoryKindEnum::class,
            'salience' => 'integer',
            'is_active' => 'boolean',
            'recall_count' => 'integer',
            'last_recalled_at' => 'datetime',
        ];
    }

    /**
     * @param  Builder<CoachMemory>  $query
     */
    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
