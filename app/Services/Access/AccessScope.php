<?php

namespace App\Services\Access;

use App\Models\Unit;
use App\Models\User;

/**
 * Resolves which organizations and units a user may see.
 *
 *  - Super Admin                      → unrestricted
 *  - organizations in organization_user → every unit of those organizations (incl. units added later)
 *  - units in user_unit_access          → those units only
 *
 * Roles decide WHAT a user may do (permissions); this class decides WHERE.
 * Never derive scope from request input.
 */
final class AccessScope
{
    /**
     * @param  list<int>  $unitIds
     * @param  list<int>  $organizationIds  organizations the user can see (direct + via units)
     * @param  list<int>  $managedOrganizationIds  organizations assigned directly (org-level admin rights)
     */
    private function __construct(
        private readonly bool $unrestricted,
        private readonly array $unitIds,
        private readonly array $organizationIds,
        private readonly array $managedOrganizationIds,
    ) {}

    public static function resolve(User $user): self
    {
        if (! $user->is_active) {
            return new self(false, [], [], []);
        }

        if ($user->isSuperAdmin()) {
            return new self(true, [], [], []);
        }

        $managedOrgIds = $user->organizations()->pluck('organizations.id')->map(fn ($id) => (int) $id)->all();
        $directUnitIds = $user->units()->pluck('units.id')->map(fn ($id) => (int) $id)->all();

        $orgUnitIds = $managedOrgIds === []
            ? []
            : Unit::whereIn('organization_id', $managedOrgIds)->pluck('id')->map(fn ($id) => (int) $id)->all();

        $unitIds = array_values(array_unique(array_merge($directUnitIds, $orgUnitIds)));

        $unitOrgIds = $directUnitIds === []
            ? []
            : Unit::whereIn('id', $directUnitIds)->pluck('organization_id')->map(fn ($id) => (int) $id)->all();

        $orgIds = array_values(array_unique(array_merge($managedOrgIds, $unitOrgIds)));

        return new self(false, $unitIds, $orgIds, $managedOrgIds);
    }

    public function isUnrestricted(): bool
    {
        return $this->unrestricted;
    }

    /** @return list<int> Only meaningful when not unrestricted. */
    public function unitIds(): array
    {
        return $this->unitIds;
    }

    /** @return list<int> Only meaningful when not unrestricted. */
    public function organizationIds(): array
    {
        return $this->organizationIds;
    }

    /** @return list<int> Organizations the user administers as a whole. */
    public function managedOrganizationIds(): array
    {
        return $this->managedOrganizationIds;
    }

    public function allowsUnit(?int $unitId): bool
    {
        return $unitId !== null && ($this->unrestricted || in_array($unitId, $this->unitIds, true));
    }

    public function allowsOrganization(?int $organizationId): bool
    {
        return $organizationId !== null
            && ($this->unrestricted || in_array($organizationId, $this->organizationIds, true));
    }

    public function managesOrganization(?int $organizationId): bool
    {
        return $organizationId !== null
            && ($this->unrestricted || in_array($organizationId, $this->managedOrganizationIds, true));
    }

    /** True when the user can assign organization-level access to others. */
    public function canGrantOrganizations(): bool
    {
        return $this->unrestricted || $this->managedOrganizationIds !== [];
    }
}
