<?php

namespace App\Services\Admin;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class RoleService
{
    public function create(User $actor, array $data): Role
    {
        $this->assertLevel($actor, (int) $data['level']);
        $permissions = $this->assertGrantablePermissions($actor, $data['permissions'] ?? []);

        return DB::transaction(function () use ($actor, $data, $permissions) {
            $role = new Role([
                'name' => $this->uniqueSlug($data['label']),
                'guard_name' => 'web',
                'label' => $data['label'],
                'description' => $data['description'] ?? null,
                'level' => (int) $data['level'],
            ]);
            $role->forceFill(['is_system' => false])->save();
            $role->syncPermissions($permissions);

            activity('admin')->causedBy($actor)->performedOn($role)->event('role_created')
                ->withProperties(['permissions' => $permissions->pluck('name')])
                ->log("Created role {$role->label}");

            return $role;
        });
    }

    public function update(User $actor, Role $role, array $data): Role
    {
        $permissions = $this->assertGrantablePermissions($actor, $data['permissions'] ?? []);

        if (! $role->is_system) {
            $this->assertLevel($actor, (int) $data['level']);
        }

        return DB::transaction(function () use ($actor, $role, $data, $permissions) {
            $before = $role->permissions->pluck('name')->all();

            // System roles keep their name and level; only label text and permissions are editable.
            $role->fill([
                'label' => $data['label'],
                'description' => $data['description'] ?? null,
                'level' => $role->is_system ? $role->level : (int) $data['level'],
            ])->save();
            $role->syncPermissions($permissions);

            activity('admin')->causedBy($actor)->performedOn($role)->event('role_updated')
                ->withProperties(['permissions_before' => $before, 'permissions_after' => $permissions->pluck('name')])
                ->log("Updated role {$role->label}");

            return $role;
        });
    }

    public function delete(User $actor, Role $role): void
    {
        if ($role->is_system) {
            throw ValidationException::withMessages(['role' => 'System roles cannot be deleted.']);
        }

        if ($role->users()->exists()) {
            throw ValidationException::withMessages(['role' => 'Remove this role from all users before deleting it.']);
        }

        activity('admin')->causedBy($actor)->performedOn($role)->event('role_deleted')
            ->log("Deleted role {$role->label}");

        $role->delete();
    }

    private function assertLevel(User $actor, int $level): void
    {
        $max = $actor->isSuperAdmin() ? 99 : $actor->roleLevel() - 1;

        if ($level < 1 || $level > $max) {
            throw ValidationException::withMessages(['level' => "Level must be between 1 and {$max}."]);
        }
    }

    /** A user can never grant a permission they do not hold themselves. */
    private function assertGrantablePermissions(User $actor, array $permissionIds)
    {
        $permissions = Permission::whereIn('id', $permissionIds)->get();

        if ($permissions->count() !== count(array_unique($permissionIds))) {
            throw ValidationException::withMessages(['permissions' => 'Unknown permission selected.']);
        }

        if (! $actor->isSuperAdmin()) {
            $held = $actor->getAllPermissions()->pluck('name');
            if ($permissions->pluck('name')->diff($held)->isNotEmpty()) {
                throw ValidationException::withMessages(['permissions' => 'You cannot grant permissions you do not hold.']);
            }
        }

        return $permissions;
    }

    private function uniqueSlug(string $label): string
    {
        $base = Str::slug($label) ?: 'role';
        $slug = $base;
        $i = 2;
        while (Role::where('name', $slug)->exists()) {
            $slug = $base.'-'.$i++;
        }

        return $slug;
    }
}
