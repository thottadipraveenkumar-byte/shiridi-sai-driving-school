<?php

namespace App\Policies;

use App\Enums\Role;
use App\Enums\TrainingSessionStatus;
use App\Models\TrainingSession;
use App\Models\User;

class TrainingSessionPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->hasAnyRole([Role::Admin, Role::Instructor])
            && $actor->hasPermission('scheduling.view');
    }

    public function view(User $actor, TrainingSession $session): bool
    {
        if ($actor->hasAnyRole([Role::Admin, Role::Instructor]) && $actor->hasPermission('scheduling.view')) {
            return true;
        }

        // Students may only view their own published, cancelled, or rescheduled sessions (never unpublished proposals)
        return $actor->hasRole(Role::Student)
            && $actor->hasPermission('student.schedule.self_view')
            && $session->enrollment?->studentProfile?->user_id === $actor->id
            && $session->status !== TrainingSessionStatus::Proposed;
    }

    public function manage(User $actor): bool
    {
        return $actor->hasAnyRole([Role::Admin, Role::Instructor])
            && $actor->hasPermission('scheduling.manage');
    }

    public function publish(User $actor): bool
    {
        return $actor->hasAnyRole([Role::Admin, Role::Instructor])
            && $actor->hasPermission('scheduling.publish');
    }
}
