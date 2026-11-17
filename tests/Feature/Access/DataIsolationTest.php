<?php

namespace Tests\Feature\Access;

use App\Models\Department;
use App\Models\Device;
use App\Models\Employee;
use App\Models\Unit;
use Tests\TestCase;

/**
 * Organization- and unit-level isolation enforced by AccessScope + the global query scope.
 */
class DataIsolationTest extends TestCase
{
    public function test_super_admin_scope_is_unrestricted(): void
    {
        $admin = $this->makeUser('super-admin');

        $this->assertTrue($admin->accessScope()->isUnrestricted());
    }

    public function test_unit_user_only_sees_their_own_units_records(): void
    {
        [, $unitA, $unitB] = $this->orgWithTwoUnits();
        Employee::factory()->forUnit($unitA)->count(2)->create();
        Employee::factory()->forUnit($unitB)->count(3)->create();
        Device::factory()->forUnit($unitB)->create();

        $officer = $this->makeUser('it-officer', [$unitA]);
        $this->actingAs($officer);

        $this->assertSame(2, Employee::count());
        $this->assertSame(0, Device::count());
        $this->assertTrue(Employee::pluck('unit_id')->every(fn ($id) => $id === $unitA->id));
    }

    public function test_organization_admin_sees_all_units_of_their_organization_including_new_ones(): void
    {
        [$org, $unitA, $unitB] = $this->orgWithTwoUnits();
        [, $otherUnit] = $this->orgWithTwoUnits();

        $orgAdmin = $this->makeUser('organization-admin', organizations: [$org]);
        $newUnit = Unit::factory()->for($org)->create(); // added after access was granted

        Employee::factory()->forUnit($unitA)->create();
        Employee::factory()->forUnit($newUnit)->create();
        Employee::factory()->forUnit($otherUnit)->create();

        $this->actingAs($orgAdmin);

        $this->assertSame(2, Employee::count());
        $this->assertTrue($orgAdmin->accessScope()->allowsUnit($newUnit->id));
        $this->assertFalse($orgAdmin->accessScope()->allowsUnit($otherUnit->id));
    }

    public function test_departments_are_scoped_by_organization(): void
    {
        [$org, $unit] = $this->orgWithTwoUnits();
        [$otherOrg] = $this->orgWithTwoUnits();
        Department::factory()->for($org)->create();
        Department::factory()->for($otherOrg)->create();

        $this->actingAs($this->makeUser('unit-admin', [$unit]));

        $this->assertSame([$org->id], Department::pluck('organization_id')->all());
    }

    public function test_user_without_any_access_sees_nothing(): void
    {
        [, $unit] = $this->orgWithTwoUnits();
        Employee::factory()->forUnit($unit)->create();

        $this->actingAs($this->makeUser('it-officer'));

        $this->assertSame(0, Employee::count());
    }

    public function test_deactivated_user_scope_is_empty(): void
    {
        [, $unit] = $this->orgWithTwoUnits();
        $officer = $this->makeUser('it-officer', [$unit], attributes: ['is_active' => false]);

        $this->assertFalse($officer->accessScope()->allowsUnit($unit->id));
    }
}
