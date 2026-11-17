<?php

namespace Database\Seeders;

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Seeder;
use Spatie\Permission\PermissionRegistrar;

/**
 * Syncs permissions and system roles from config/itams.php. Idempotent: safe to re-run
 * after adding permissions. Custom roles created in the UI are left untouched.
 */
class RolePermissionSeeder extends Seeder
{
    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (config('itams.permissions') as $group => $definition) {
            foreach ($definition['permissions'] as $name => $label) {
                Permission::updateOrCreate(
                    ['name' => $name, 'guard_name' => 'web'],
                    ['group' => $group, 'label' => $label],
                );
            }
        }

        foreach (config('itams.roles') as $name => $definition) {
            $role = Role::firstOrNew(['name' => $name, 'guard_name' => 'web']);
            $role->fill([
                'label' => $definition['label'],
                'description' => $definition['description'],
                'level' => $definition['level'],
            ]);
            $role->forceFill(['is_system' => true])->save();
            $role->syncPermissions(array_unique($definition['permissions']));
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
