<?php

namespace App\Policies;

use App\Enums\Role;
use App\Models\SessionAttendance;
use App\Models\User;

class SessionAttendancePolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->hasAnyRole([Role::Admin, Role::Instructor])
            && $actor->hasPermission('attendance.view');
    }

    public function record(User $actor): bool
    {
        return $actor->hasAnyRole([Role::Admin, Role::Instructor])
            && $actor->hasPermission('attendance.record');
    }

    public function correct(User $actor, SessionAttendance $attendance): bool
    {
        return $actor->hasAnyRole([Role::Admin, Role::Instructor])
            && $actor->hasPermission('attendance.correct');
    }
}
