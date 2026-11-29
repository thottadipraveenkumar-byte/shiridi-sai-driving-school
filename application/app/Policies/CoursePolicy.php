<?php

namespace App\Policies;

use App\Enums\Role;
use App\Models\Course;
use App\Models\User;

class CoursePolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->hasAnyRole([Role::Admin, Role::Instructor])
            && $actor->hasPermission('courses.view');
    }

    public function create(User $actor): bool
    {
        return $actor->hasRole(Role::Admin)
            && $actor->hasPermission('courses.manage');
    }

    public function update(User $actor, Course $course): bool
    {
        return $actor->hasRole(Role::Admin)
            && $actor->hasPermission('courses.manage');
    }
}
