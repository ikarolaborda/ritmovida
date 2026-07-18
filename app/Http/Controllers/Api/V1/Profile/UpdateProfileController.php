<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Profile;

use App\Actions\Scale\RecalculateBodyComposition;
use App\Http\Requests\Api\V1\UpdateProfileRequest;
use App\Http\Resources\Api\V1\UserResource;
use App\Models\Profile;

final class UpdateProfileController
{
    public function __construct(private readonly RecalculateBodyComposition $recalculate) {}

    public function __invoke(UpdateProfileRequest $request): UserResource
    {
        $user = $request->user();
        $data = $request->validated();

        // Only touch the locale when the client sent it (sometimes-validated), so a profile update
        // that omits it never wipes the user's chosen language.
        if (array_key_exists(UpdateProfileRequest::LOCALE, $data)) {
            $user->forceFill(['locale' => $data[UpdateProfileRequest::LOCALE]])->save();
        }

        Profile::query()->updateOrCreate(
            ['user_id' => $user->id],
            [
                'sex' => $data[UpdateProfileRequest::SEX] ?? null,
                'dob' => $data[UpdateProfileRequest::DOB] ?? null,
                'height_cm' => $data[UpdateProfileRequest::HEIGHT_CM] ?? null,
                'activity_level' => $data[UpdateProfileRequest::ACTIVITY_LEVEL] ?? null,
                'is_diabetic' => (bool) ($data[UpdateProfileRequest::IS_DIABETIC] ?? false),
                'diabetes_type' => ($data[UpdateProfileRequest::IS_DIABETIC] ?? false)
                    ? $data[UpdateProfileRequest::DIABETES_TYPE]
                    : null,
                'target_weight_g' => $data[UpdateProfileRequest::TARGET_WEIGHT_G] ?? null,
                'target_calories_kcal' => $data[UpdateProfileRequest::TARGET_CALORIES_KCAL] ?? null,
            ],
        );

        // Body composition is derived from profile anchors (height, age, sex), so
        // existing readings are backfilled whenever the profile changes.
        $user->load('profile');
        $this->recalculate->forUser($user);

        return UserResource::make($user->load('profile'));
    }
}
