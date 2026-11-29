<?php

namespace App\Policies;

use App\Enums\Role;
use App\Models\User;

class UserPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->hasRole(Role::Admin) && $actor->hasPermission('users.view');
    }

    public function create(User $actor): bool
    {
        return $actor->hasRole(Role::Admin) && $actor->hasPermission('users.manage');
    }

    public function updateStatus(User $actor, User $target): bool
    {
        if (! $actor->hasRole(Role::Admin) || ! $actor->hasPermission('users.manage')) {
            return false;
        }

        // Prevent Admin from locking themselves out.
        return $actor->id !== $target->id;
    }

    public function updateRole(User $actor, User $target): bool
    {
        if (! $actor->hasRole(Role::Admin) || ! $actor->hasPermission('users.manage')) {
            return false;
        }

        // Prevent Admin from demoting themselves.
        return $actor->id !== $target->id;
    }
}
