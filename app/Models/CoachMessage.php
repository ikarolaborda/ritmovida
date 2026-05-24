<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\CoachMessageFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['coach_conversation_id', 'role', 'content', 'tool_calls'])]
class CoachMessage extends Model
{
    /** @use HasFactory<CoachMessageFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'tool_calls' => 'array',
        ];
    }

    /**
     * @return BelongsTo<CoachConversation, $this>
     */
    public function conversation(): BelongsTo
    {
        return $this->belongsTo(CoachConversation::class, 'coach_conversation_id');
    }
}
