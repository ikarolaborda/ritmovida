<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\TherapyGuardianConsentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'user_id',
    'guardian_name',
    'guardian_contact',
    'notice_version',
    'consented_at',
    'revoked_at',
])]
class TherapyGuardianConsent extends Model
{
    /** @use HasFactory<TherapyGuardianConsentFactory> */
    use HasFactory;

    /**
     * @return array<string, string|class-string>
     */
    protected function casts(): array
    {
        return [
            'consented_at' => 'immutable_datetime',
            'revoked_at' => 'immutable_datetime',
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
