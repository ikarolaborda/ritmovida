<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\SubscriptionStatusEnum;
use Database\Factories\SubscriptionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'user_id',
    'original_transaction_id',
    'product_id',
    'status',
    'app_account_token',
    'environment',
    'current_period_end',
    'revoked_at',
    'auto_renew_status',
    'last_transaction_id',
    'last_signed_at',
    'raw_payload',
])]
class Subscription extends Model
{
    /** @use HasFactory<SubscriptionFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => SubscriptionStatusEnum::class,
            'current_period_end' => 'datetime',
            'revoked_at' => 'datetime',
            'last_signed_at' => 'datetime',
            'auto_renew_status' => 'boolean',
            'raw_payload' => 'array',
        ];
    }

    public function isEntitled(): bool
    {
        return $this->status->isEntitled();
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
