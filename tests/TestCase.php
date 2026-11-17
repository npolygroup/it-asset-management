<?php

namespace Tests;

use App\Models\Organization;
use App\Models\Unit;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    use RefreshDatabase;

    /** Every test starts with the system roles and permissions. */
    protected bool $seed = true;

    protected string $seeder = RolePermissionSeeder::class;

    protected function makeUser(string $role, array $units = [], array $organizations = [], array $attributes = []): User
    {
        $user = User::factory()->create($attributes);
        $user->assignRole($role);
        $user->units()->attach(collect($units)->pluck('id'));
        $user->organizations()->attach(collect($organizations)->pluck('id'));

        return $user->fresh();
    }

    /** @return array{0: Organization, 1: Unit, 2: Unit} an organization with two units */
    protected function orgWithTwoUnits(): array
    {
        $org = Organization::factory()->create();

        return [$org, Unit::factory()->for($org)->create(), Unit::factory()->for($org)->create()];
    }
}
