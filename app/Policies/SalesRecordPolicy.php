<?php

namespace App\Policies;

use App\Models\SalesRecord;
use App\Models\User;

class SalesRecordPolicy
{
    public function view(User $user, SalesRecord $record): bool
    {
        return $user->canAccessRecord($record);
    }

    public function create(User $user): bool
    {
        return $user->can('create-data') && $user->hasValidOrgScope();
    }

    public function update(User $user, SalesRecord $record): bool
    {
        return $user->can('edit-data') && $user->canAccessRecord($record);
    }

    public function delete(User $user, SalesRecord $record): bool
    {
        return $user->can('delete-data') && $user->canAccessRecord($record);
    }

    public function restore(User $user, SalesRecord $record): bool
    {
        return $user->can('delete-data') && $user->canAccessRecord($record);
    }

    public function viewMargin(User $user): bool
    {
        return $user->can('view-margin');
    }
}
