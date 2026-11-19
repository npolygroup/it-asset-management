<?php

namespace App\Services\Admin;

use App\Models\Organization;
use App\Models\Role;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * All writes to users, their roles and their organization/unit access.
 *
 * Privilege-escalation rules (enforced here, not only in the UI):
 *  - roles granted must be below the actor's own level (Super Admin: any)
 *  - units granted must be inside the actor's scope
 *  - organizations can only be granted by Super Admin / organization admins, within their organizations
 *  - access the actor cannot see is preserved untouched on update
 */
class UserService
{
    /**
     * @param  array{name:string,username:string,email:string,employee_id?:int|null,is_active?:bool,password?:string|null,roles:list<int>,units?:list<int>,organizations?:list<int>}  $data
     * @return array{0: User, 1: string|null} the user and the generated temporary password (if any)
     */
    public function create(User $actor, array $data): array
    {
        $roles = $this->assertGrantableRoles($actor, $data['roles']);
        $unitIds = $this->assertGrantableUnits($actor, $data['units'] ?? []);
        $orgIds = $this->assertGrantableOrganizations($actor, $data['organizations'] ?? []);
        $this->assertKeepsUserVisible($actor, $unitIds, $orgIds);

        $generated = empty($data['password']) ? $this->temporaryPassword() : null;

        $user = DB::transaction(function () use ($actor, $data, $roles, $unitIds, $orgIds, $generated) {
            $user = new User([
                'name' => $data['name'],
                'username' => Str::lower($data['username']),
                'email' => Str::lower($data['email']),
                'employee_id' => $data['employee_id'] ?? null,
            ]);
            $user->forceFill([
                'password' => $generated ?? $data['password'],
                'is_active' => (bool) ($data['is_active'] ?? true),
                'must_change_password' => true,
            ])->save();

            $user->syncRoles($roles);
            $this->attach($user, $actor, $unitIds, $orgIds);

            activity('admin')->causedBy($actor)->performedOn($user)->event('user_created')
                ->withProperties([
                    'roles' => $roles->pluck('name'),
                    'units' => $unitIds,
                    'organizations' => $orgIds,
                ])->log("Created user {$user->username}");

            return $user;
        });

        return [$user, $generated];
    }

    public function update(User $actor, User $user, array $data): User
    {
        $roles = $this->assertGrantableRoles($actor, $data['roles']);
        $scope = $actor->accessScope();

        // Keep access outside the actor's view; replace only what the actor controls.
        $currentUnits = $user->units()->pluck('units.id')->map(fn ($id) => (int) $id);
        $currentOrgs = $user->organizations()->pluck('organizations.id')->map(fn ($id) => (int) $id);

        $hiddenUnits = $scope->isUnrestricted() ? collect()
            : $currentUnits->reject(fn ($id) => $scope->allowsUnit($id));
        $hiddenOrgs = $scope->isUnrestricted() ? collect()
            : $currentOrgs->reject(fn ($id) => $scope->managesOrganization($id));

        $unitIds = $this->assertGrantableUnits($actor, $data['units'] ?? []);
        $orgIds = $scope->canGrantOrganizations()
            ? $this->assertGrantableOrganizations($actor, $data['organizations'] ?? [])
            : $currentOrgs->all(); // cannot touch organization access at all

        $finalUnits = $hiddenUnits->merge($unitIds)->unique()->values()->all();
        $finalOrgs = $hiddenOrgs->merge($orgIds)->unique()->values()->all();
        $this->assertKeepsUserVisible($actor, $finalUnits, $finalOrgs);

        return DB::transaction(function () use ($actor, $user, $data, $roles, $finalUnits, $finalOrgs, $currentUnits, $currentOrgs) {
            $before = ['roles' => $user->roles->pluck('name')->all()];

            $user->fill([
                'name' => $data['name'],
                'username' => Str::lower($data['username']),
                'email' => Str::lower($data['email']),
                'employee_id' => $data['employee_id'] ?? null,
            ]);
            $user->forceFill(['is_active' => (bool) ($data['is_active'] ?? $user->is_active)]);
            $dirty = array_keys($user->getDirty());
            $user->save();

            $user->syncRoles($roles);
            $user->units()->sync($this->pivot($finalUnits, $actor, $currentUnits->all()));
            $user->organizations()->sync($this->pivot($finalOrgs, $actor, $currentOrgs->all()));
            $user->refreshAccessScope();

            if (! $user->is_active) {
                $this->terminateSessions($user);
            }

            activity('admin')->causedBy($actor)->performedOn($user)->event('user_updated')
                ->withProperties([
                    'changed_fields' => $dirty,
                    'roles_before' => $before['roles'],
                    'roles_after' => $roles->pluck('name'),
                    'units' => $finalUnits,
                    'organizations' => $finalOrgs,
                ])->log("Updated user {$user->username}");

            return $user;
        });
    }

    public function setActive(User $actor, User $user, bool $active): void
    {
        $user->forceFill(['is_active' => $active])->save();

        if (! $active) {
            $this->terminateSessions($user);
        }

        activity('admin')->causedBy($actor)->performedOn($user)
            ->event($active ? 'user_activated' : 'user_deactivated')
            ->log(($active ? 'Activated' : 'Deactivated')." user {$user->username}");
    }

    /** 6-character one-time password (letters + digits, no look-alikes); the user must change it at first login. */
    private function temporaryPassword(): string
    {
        $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghjkmnpqrstuvwxyz23456789';
        $max = strlen($alphabet) - 1;

        return implode('', array_map(fn () => $alphabet[random_int(0, $max)], range(1, 6)));
    }

    /** @return string the one-time temporary password */
    public function resetPassword(User $actor, User $user): string
    {
        $temporary = $this->temporaryPassword();

        $user->forceFill([
            'password' => $temporary,
            'must_change_password' => true,
            'remember_token' => Str::random(60),
        ])->save();

        $this->terminateSessions($user);

        activity('admin')->causedBy($actor)->performedOn($user)->event('password_reset')
            ->log("Reset password of {$user->username}");

        return $temporary;
    }

    public function delete(User $actor, User $user): void
    {
        DB::transaction(function () use ($actor, $user) {
            $this->terminateSessions($user);
            $user->forceFill(['is_active' => false])->save();
            $user->delete(); // soft delete keeps every audit reference intact

            activity('admin')->causedBy($actor)->performedOn($user)->event('user_deleted')
                ->log("Deleted user {$user->username}");
        });
    }

    // ---------------------------------------------------------------------

    /** @return \Illuminate\Support\Collection<int, Role> */
    private function assertGrantableRoles(User $actor, array $roleIds)
    {
        $roles = Role::whereIn('id', $roleIds)->get();
        $allowed = Role::assignableBy($actor)->whereIn('id', $roleIds)->pluck('id');

        if ($roles->isEmpty() || $allowed->count() !== $roles->count()) {
            throw ValidationException::withMessages(['roles' => 'You cannot assign one or more of the selected roles.']);
        }

        return $roles;
    }

    /** @return list<int> */
    private function assertGrantableUnits(User $actor, array $unitIds): array
    {
        $unitIds = array_values(array_unique(array_map('intval', $unitIds)));
        $visible = Unit::visibleTo($actor)->whereIn('id', $unitIds)->count();

        if ($visible !== count($unitIds)) {
            throw ValidationException::withMessages(['units' => 'You cannot grant access to one or more of the selected units.']);
        }

        return $unitIds;
    }

    /** @return list<int> */
    private function assertGrantableOrganizations(User $actor, array $orgIds): array
    {
        $orgIds = array_values(array_unique(array_map('intval', $orgIds)));

        if ($orgIds === []) {
            return [];
        }

        $scope = $actor->accessScope();
        $existing = Organization::whereIn('id', $orgIds)->count();
        $allowed = collect($orgIds)->every(fn ($id) => $scope->managesOrganization($id));

        if (! $scope->canGrantOrganizations() || ! $allowed || $existing !== count($orgIds)) {
            throw ValidationException::withMessages(['organizations' => 'You cannot grant access to one or more of the selected organizations.']);
        }

        return $orgIds;
    }

    /** A non-super-admin must not create a user they themselves can no longer see or manage. */
    private function assertKeepsUserVisible(User $actor, array $unitIds, array $orgIds): void
    {
        $scope = $actor->accessScope();

        if ($scope->isUnrestricted()) {
            return;
        }

        $inScope = collect($unitIds)->contains(fn ($id) => $scope->allowsUnit((int) $id))
            || collect($orgIds)->contains(fn ($id) => $scope->managesOrganization((int) $id));

        if (! $inScope) {
            throw ValidationException::withMessages(['units' => 'Grant at least one unit within your scope.']);
        }
    }

    private function attach(User $user, User $actor, array $unitIds, array $orgIds): void
    {
        $user->units()->sync($this->pivot($unitIds, $actor, []));
        $user->organizations()->sync($this->pivot($orgIds, $actor, []));
    }

    /** Pivot payload; existing rows keep their original granted_by. */
    private function pivot(array $ids, User $actor, array $existing): array
    {
        $payload = [];
        foreach ($ids as $id) {
            $payload[$id] = in_array($id, $existing, true) ? [] : ['granted_by' => $actor->id, 'created_at' => now()];
        }

        return $payload;
    }

    private function terminateSessions(User $user): void
    {
        DB::table('sessions')->where('user_id', $user->id)->delete();
        $user->forceFill(['remember_token' => Str::random(60)])->saveQuietly();
    }
}
