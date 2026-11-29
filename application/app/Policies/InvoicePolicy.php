<?php

namespace App\Policies;

use App\Enums\Role;
use App\Models\Invoice;
use App\Models\User;

class InvoicePolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->hasAnyRole([Role::Admin, Role::Instructor])
            && $actor->hasPermission('finance.invoices.view');
    }

    public function view(User $actor, Invoice $invoice): bool
    {
        if ($actor->hasAnyRole([Role::Admin, Role::Instructor]) && $actor->hasPermission('finance.invoices.view')) {
            return true;
        }

        return $actor->hasRole(Role::Student)
            && $actor->hasPermission('student.finance.self_view')
            && $invoice->studentProfile?->user_id === $actor->id;
    }

    public function manage(User $actor): bool
    {
        return $actor->hasAnyRole([Role::Admin, Role::Instructor])
            && $actor->hasPermission('finance.invoices.manage');
    }

    public function applyDiscount(User $actor): bool
    {
        return $actor->hasAnyRole([Role::Admin, Role::Instructor])
            && $actor->hasPermission('finance.discounts.apply');
    }

    public function adjust(User $actor): bool
    {
        return $actor->hasAnyRole([Role::Admin, Role::Instructor])
            && $actor->hasPermission('finance.adjustments.manage');
    }
}
