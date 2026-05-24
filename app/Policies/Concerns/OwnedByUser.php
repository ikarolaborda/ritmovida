<?php

declare(strict_types=1);

namespace App\Policies\Concerns;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * Apply uniform `owner-only` CRUD authorization to a policy whose target model
 * has a `user_id` column. Used by every per-user resource in Heartbeat (scale
 * readings, daily logs, goals, etc.) so each policy stays a one-liner.
 */
trait OwnedByUser
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, Model $model): bool
    {
        return $this->isOwner($user, $model);
    }

    public function create(User $user): bool
    {
        return true;
    }

    public function update(User $user, Model $model): bool
    {
        return $this->isOwner($user, $model);
    }

    public function delete(User $user, Model $model): bool
    {
        return $this->isOwner($user, $model);
    }

    public function restore(User $user, Model $model): bool
    {
        return $this->isOwner($user, $model);
    }

    public function forceDelete(User $user, Model $model): bool
    {
        return $this->isOwner($user, $model);
    }

    private function isOwner(User $user, Model $model): bool
    {
        return (int) $model->getAttribute('user_id') === (int) $user->getKey();
    }
}
