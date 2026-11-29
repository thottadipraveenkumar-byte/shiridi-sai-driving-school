<?php

namespace App\Policies;

use App\Enums\Role;
use App\Models\CourseEnrollment;
use App\Models\User;

class CourseEnrollmentPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->hasAnyRole([Role::Admin, Role::Instructor])
            && $actor->hasPermission('enrollments.view');
    }

    public function view(User $actor, CourseEnrollment $enrollment): bool
    {
        if ($actor->hasAnyRole([Role::Admin, Role::Instructor]) && $actor->hasPermission('enrollments.view')) {
            return true;
        }

        return $actor->hasRole(Role::Student)
            && $actor->hasPermission('student.enrollments.self_view')
            && $enrollment->studentProfile?->user_id === $actor->id;
    }

    public function create(User $actor): bool
    {
        return $actor->hasAnyRole([Role::Admin, Role::Instructor])
            && $actor->hasPermission('enrollments.create');
    }

    public function cancel(User $actor, CourseEnrollment $enrollment): bool
    {
        return $actor->hasRole(Role::Admin)
            && $actor->hasPermission('enrollments.manage');
    }

    public function validateCompletion(User $actor, CourseEnrollment $enrollment): bool
    {
        return $actor->hasAnyRole([Role::Admin, Role::Instructor])
            && $actor->hasPermission('completion.validate');
    }
}
