<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\SubscriptionEventFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

#[Fillable([
    'notification_uuid',
    'type',
    'subtype',
    'original_transaction_id',
    'signed_payload',
    'signed_at',
    'processed_at',
    'processing_error',
])]
class SubscriptionEvent extends Model
{
    /** @use HasFactory<SubscriptionEventFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'signed_at' => 'datetime',
            'processed_at' => 'datetime',
        ];
    }
}
