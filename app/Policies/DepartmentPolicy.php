<?php

namespace App\Policies;

use App\Models\Department;
use App\Models\User;

class DepartmentPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->can('department.manage');
    }

    public function create(User $actor): bool
    {
        return $actor->can('department.manage');
    }

    public function update(User $actor, Department $department): bool
    {
        return $actor->can('department.manage') && $actor->accessScope()->allowsOrganization($department->organization_id);
    }

    public function delete(User $actor, Department $department): bool
    {
        return $this->update($actor, $department);
    }
}
