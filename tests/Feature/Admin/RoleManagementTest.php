<?php

namespace Tests\Feature\Admin;

use App\Models\Permission;
use App\Models\Role;
use Tests\TestCase;

class RoleManagementTest extends TestCase
{
    public function test_super_admin_creates_a_custom_role_with_permissions(): void
    {
        $admin = $this->makeUser('super-admin');
        $perms = Permission::whereIn('name', ['device.view', 'report.view'])->pluck('id')->all();

        $this->actingAs($admin)->post(route('admin.roles.store'), [
            'label' => 'Store Keeper', 'description' => 'Stock only', 'level' => 15, 'permissions' => $perms,
        ])->assertRedirect(route('admin.roles.index'));

        $role = Role::where('name', 'store-keeper')->firstOrFail();
        $this->assertFalse($role->is_system);
        $this->assertEqualsCanonicalizing(['device.view', 'report.view'], $role->permissions->pluck('name')->all());
    }

    public function test_role_level_must_be_below_super_admin(): void
    {
        $admin = $this->makeUser('super-admin');

        $this->actingAs($admin)->post(route('admin.roles.store'), ['label' => 'Too High', 'level' => 100])
            ->assertSessionHasErrors('level');
    }

    public function test_super_admin_role_cannot_be_edited_and_system_roles_cannot_be_deleted(): void
    {
        $admin = $this->makeUser('super-admin');

        $this->actingAs($admin)->get(route('admin.roles.edit', Role::findByName('super-admin')))->assertForbidden();
        $this->actingAs($admin)->delete(route('admin.roles.destroy', Role::findByName('it-officer')))->assertForbidden();
    }

    public function test_system_role_keeps_its_level_when_edited(): void
    {
        $admin = $this->makeUser('super-admin');
        $role = Role::findByName('it-officer');

        $this->actingAs($admin)->put(route('admin.roles.update', $role), [
            'label' => 'IT Officer', 'level' => 95, 'permissions' => [Permission::findByName('device.view')->id],
        ])->assertRedirect();

        $this->assertSame(40, $role->fresh()->level);
        $this->assertSame(['device.view'], $role->fresh()->permissions->pluck('name')->all());
    }

    public function test_users_without_role_permission_are_forbidden(): void
    {
        [$org] = $this->orgWithTwoUnits();
        $orgAdmin = $this->makeUser('organization-admin', organizations: [$org]);

        $this->actingAs($orgAdmin)->get(route('admin.roles.index'))->assertForbidden();
        $this->actingAs($orgAdmin)->post(route('admin.roles.store'), ['label' => 'X', 'level' => 5])->assertForbidden();
    }

    public function test_role_in_use_cannot_be_deleted(): void
    {
        $admin = $this->makeUser('super-admin');
        $role = Role::create(['name' => 'temp', 'guard_name' => 'web', 'label' => 'Temp', 'level' => 5]);
        $this->makeUser('temp');

        $this->actingAs($admin)->delete(route('admin.roles.destroy', $role))->assertSessionHasErrors('role');
        $this->assertModelExists($role);
    }
}
