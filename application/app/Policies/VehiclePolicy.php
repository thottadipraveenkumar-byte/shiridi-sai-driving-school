<?php

namespace App\Policies;

use App\Enums\Role;
use App\Models\User;
use App\Models\Vehicle;

class VehiclePolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->hasAnyRole([Role::Admin, Role::Instructor])
            && $actor->hasPermission('vehicles.view');
    }

    public function manage(User $actor): bool
    {
        return $actor->hasRole(Role::Admin)
            && $actor->hasPermission('vehicles.manage');
    }
}
