<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Food;
use App\Models\User;

/**
 * Foods are a shared catalog. Any authenticated user can view; admin moderation
 * for create/update/delete will come with the admin overlay.
 */
class FoodPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, Food $food): bool
    {
        return true;
    }

    public function create(User $user): bool
    {
        return true;
    }

    public function update(User $user, Food $food): bool
    {
        return false;
    }

    public function delete(User $user, Food $food): bool
    {
        return false;
    }
}
