<?php

namespace App\Policies;

use App\Enums\Role;
use App\Models\User;

class DocumentTemplatePolicy
{
    public function manage(User $actor): bool
    {
        return $actor->hasRole(Role::Admin)
            && $actor->hasPermission('documents.templates.manage');
    }
}
