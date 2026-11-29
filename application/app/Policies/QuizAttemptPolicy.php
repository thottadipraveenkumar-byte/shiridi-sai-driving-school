<?php

namespace App\Policies;

use App\Enums\Role;
use App\Models\QuizAttempt;
use App\Models\User;

class QuizAttemptPolicy
{
    public function view(User $actor, QuizAttempt $attempt): bool
    {
        if ($actor->hasAnyRole([Role::Admin, Role::Instructor]) && $actor->hasPermission('learning.view')) {
            return true;
        }

        return $actor->hasRole(Role::Student)
            && $actor->hasPermission('student.learning.access')
            && $attempt->studentProfile?->user_id === $actor->id;
    }

    public function submit(User $actor, QuizAttempt $attempt): bool
    {
        return $actor->hasRole(Role::Student)
            && $actor->hasPermission('student.learning.access')
            && $attempt->studentProfile?->user_id === $actor->id;
    }
}
