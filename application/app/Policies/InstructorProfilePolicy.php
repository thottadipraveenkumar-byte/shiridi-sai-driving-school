<?php

namespace App\Policies;

use App\Enums\Role;
use App\Models\InstructorProfile;
use App\Models\User;

class InstructorProfilePolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->hasRole(Role::Admin);
    }

    public function view(User $actor, InstructorProfile $profile): bool
    {
        if ($actor->hasRole(Role::Admin)) {
            return true;
        }

        return $actor->hasRole(Role::Instructor) && $actor->id === $profile->user_id;
    }

    public function update(User $actor, InstructorProfile $profile): bool
    {
        return $actor->hasRole(Role::Admin);
    }
}
