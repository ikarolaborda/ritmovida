<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\CoachConversationFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['user_id', 'title'])]
class CoachConversation extends Model
{
    /** @use HasFactory<CoachConversationFactory> */
    use HasFactory;

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return HasMany<CoachMessage, $this>
     */
    public function messages(): HasMany
    {
        return $this->hasMany(CoachMessage::class)->orderBy('id');
    }
}
