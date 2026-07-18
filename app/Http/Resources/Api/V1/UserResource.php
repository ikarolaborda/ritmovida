<?php

declare(strict_types=1);

namespace App\Http\Resources\Api\V1;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin User
 */
class UserResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            /* The user's chosen locale, or null to follow the app default — clients distinguish the two. */
            'locale' => $this->locale,
            'email_verified_at' => $this->email_verified_at?->toIso8601String(),
            /* Server-generated StoreKit2 correlation id; not an auth secret, never client-writable. Null until first minted (see MeController). */
            'app_account_token' => $this->app_account_token,
            'profile' => $this->whenLoaded('profile', fn () => $this->profile === null ? null : [
                'sex' => $this->profile->sex?->value,
                'dob' => $this->profile->dob?->toDateString(),
                'height_cm' => $this->profile->height_cm,
                'activity_level' => $this->profile->activity_level?->value,
                'is_diabetic' => $this->profile->is_diabetic,
                'diabetes_type' => $this->profile->diabetes_type?->value,
                'target_weight_g' => $this->profile->target_weight_g,
                'target_calories_kcal' => $this->profile->target_calories_kcal,
                'timezone' => $this->profile->timezone,
            ]),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
