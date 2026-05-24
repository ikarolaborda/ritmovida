<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\AiRecommendationKindEnum;
use Database\Factories\AiRecommendationFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'user_id',
    'kind',
    'title',
    'body_md',
    'generated_at',
    'prompt_snapshot',
    'tool_calls',
    'sources',
])]
class AiRecommendation extends Model
{
    /** @use HasFactory<AiRecommendationFactory> */
    use HasFactory;

    /**
     * @return array<string, string|class-string>
     */
    protected function casts(): array
    {
        return [
            'kind' => AiRecommendationKindEnum::class,
            'generated_at' => 'datetime',
            'prompt_snapshot' => 'array',
            'tool_calls' => 'array',
            'sources' => 'array',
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
