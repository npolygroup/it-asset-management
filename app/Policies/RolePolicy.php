<?php

namespace App\Policies;

use App\Models\Role;
use App\Models\User;

class RolePolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->can('role.manage');
    }

    public function create(User $actor): bool
    {
        return $actor->can('role.manage');
    }

    public function update(User $actor, Role $role): bool
    {
        if (! $actor->can('role.manage') || $role->name === config('itams.super_admin_role')) {
            return false;
        }

        return $actor->isSuperAdmin() || $role->level < $actor->roleLevel();
    }

    public function delete(User $actor, Role $role): bool
    {
        return ! $role->is_system && $this->update($actor, $role);
    }
}
