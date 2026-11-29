<?php

namespace App\Policies;

use App\Enums\Role;
use App\Models\IssuedDocument;
use App\Models\User;

class IssuedDocumentPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->hasAnyRole([Role::Admin, Role::Instructor])
            && $actor->hasPermission('documents.view');
    }

    public function view(User $actor, IssuedDocument $document): bool
    {
        if ($actor->hasAnyRole([Role::Admin, Role::Instructor]) && $actor->hasPermission('documents.view')) {
            return true;
        }

        return $actor->hasRole(Role::Student)
            && $actor->hasPermission('student.documents.self_view')
            && $document->studentProfile?->user_id === $actor->id;
    }

    public function generate(User $actor): bool
    {
        return $actor->hasAnyRole([Role::Admin, Role::Instructor])
            && $actor->hasPermission('documents.generate');
    }

    public function issueCertificate(User $actor): bool
    {
        return $actor->hasAnyRole([Role::Admin, Role::Instructor])
            && $actor->hasPermission('certificates.issue');
    }

    public function reissue(User $actor): bool
    {
        return $actor->hasRole(Role::Admin)
            && $actor->hasPermission('documents.reissue');
    }
}
