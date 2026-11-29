<?php

namespace App\Policies;

use App\Enums\Role;
use App\Models\Receipt;
use App\Models\User;

class ReceiptPolicy
{
    public function view(User $actor, Receipt $receipt): bool
    {
        if ($actor->hasAnyRole([Role::Admin, Role::Instructor]) && $actor->hasPermission('finance.receipts.view')) {
            return true;
        }

        return $actor->hasRole(Role::Student)
            && $actor->hasPermission('student.finance.self_view')
            && $receipt->studentProfile?->user_id === $actor->id;
    }
}
