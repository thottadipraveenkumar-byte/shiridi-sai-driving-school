<?php

namespace App\Policies;

use App\Enums\Role;
use App\Models\StudentProfile;
use App\Models\User;

class StudentProfilePolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->hasAnyRole([Role::Admin, Role::Instructor])
            && $actor->hasPermission('students.profile.view');
    }

    public function view(User $actor, StudentProfile $profile): bool
    {
        if ($actor->hasAnyRole([Role::Admin, Role::Instructor]) && $actor->hasPermission('students.profile.view')) {
            return true;
        }

        return $actor->hasRole(Role::Student)
            && $actor->hasPermission('student.profile.self_view')
            && $actor->id === $profile->user_id;
    }

    public function create(User $actor): bool
    {
        return $actor->hasAnyRole([Role::Admin, Role::Instructor])
            && $actor->hasPermission('students.profile.create');
    }

    public function update(User $actor, StudentProfile $profile): bool
    {
        return $actor->hasAnyRole([Role::Admin, Role::Instructor])
            && $actor->hasPermission('students.profile.update');
    }

    public function selfUpdate(User $actor, StudentProfile $profile): bool
    {
        return $actor->hasRole(Role::Student)
            && $actor->hasPermission('student.profile.self_update')
            && $actor->id === $profile->user_id;
    }
}
