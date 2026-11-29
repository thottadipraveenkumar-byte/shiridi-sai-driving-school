<?php

namespace App\Policies;

use App\Enums\Role;
use App\Models\RescheduleRequest;
use App\Models\User;

class RescheduleRequestPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->hasAnyRole([Role::Admin, Role::Instructor])
            && $actor->hasPermission('reschedules.review');
    }

    public function review(User $actor, RescheduleRequest $request): bool
    {
        return $actor->hasAnyRole([Role::Admin, Role::Instructor])
            && $actor->hasPermission('reschedules.review');
    }

    public function viewOwn(User $actor, RescheduleRequest $request): bool
    {
        return $actor->hasRole(Role::Student)
            && $request->studentProfile?->user_id === $actor->id;
    }
}
