<?php

namespace App\Policies;

use App\Models\Unit;
use App\Models\User;

/** Units can be managed by Super Admin (all) and Organization Admins (their organizations only). */
class UnitPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->can('unit.manage');
    }

    public function create(User $actor): bool
    {
        return $actor->can('unit.manage') && $actor->accessScope()->canGrantOrganizations();
    }

    public function update(User $actor, Unit $unit): bool
    {
        return $actor->can('unit.manage') && $actor->accessScope()->managesOrganization($unit->organization_id);
    }
}
