<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * Creates the first Super Admin. Credentials come from .env (ITAMS_SUPERADMIN_*).
 * If no password is configured a random one is generated and printed once.
 * The account must change its password at first login.
 */
class SuperAdminSeeder extends Seeder
{
    public function run(): void
    {
        $cfg = config('itams.bootstrap');

        if (User::withTrashed()->where('username', $cfg['super_admin_username'])->exists()) {
            $this->command?->info('Super Admin already exists, skipped.');

            return;
        }

        $password = $cfg['super_admin_password'] ?: Str::password(16);

        $user = new User([
            'name' => 'Super Administrator',
            'username' => $cfg['super_admin_username'],
            'email' => $cfg['super_admin_email'],
        ]);
        $user->forceFill([
            'password' => $password,
            'is_active' => true,
            'must_change_password' => true,
        ])->save();
        $user->assignRole(config('itams.super_admin_role'));

        if (! $cfg['super_admin_password']) {
            $this->command?->warn("Super Admin created: username [{$user->username}] temporary password [{$password}]");
            $this->command?->warn('Store it now — it will not be shown again.');
        }
    }
}
