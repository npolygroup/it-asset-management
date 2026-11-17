<?php

namespace App\Policies;

use App\Models\Organization;
use App\Models\User;

class OrganizationPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->can('organization.manage');
    }

    public function create(User $actor): bool
    {
        return $actor->can('organization.manage');
    }

    public function update(User $actor, Organization $organization): bool
    {
        return $actor->can('organization.manage') && $actor->accessScope()->managesOrganization($organization->id);
    }
}
