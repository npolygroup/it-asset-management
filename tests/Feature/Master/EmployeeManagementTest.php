<?php

namespace Tests\Feature\Master;

use App\Enums\EmployeeStatus;
use App\Models\Department;
use App\Models\DeviceAssignment;
use App\Models\Employee;
use App\Models\HandoverItem;
use Tests\TestCase;

class EmployeeManagementTest extends TestCase
{
    private function payload(array $overrides = []): array
    {
        return array_merge([
            'employee_code' => '8001',
            'name' => 'New Joiner',
            'designation' => 'Executive',
            'email' => 'joiner@example.com',
            'mobile' => '01700000000',
            'ip_address' => '192.168.252.53',
            'joining_date' => '2026-01-01',
        ], $overrides);
    }

    public function test_officer_creates_employee_with_organization_and_unit(): void
    {
        [$org, $unitA] = $this->orgWithTwoUnits();
        $officer = $this->makeUser('it-officer', [$unitA]);

        $this->actingAs($officer)->post(route('employees.store'), $this->payload([
            'organization_id' => $org->id,
            'unit_id' => $unitA->id,
        ]))->assertRedirect();

        $employee = Employee::where('employee_code', '8001')->firstOrFail();
        $this->assertSame($org->id, $employee->organization_id);
        $this->assertSame('manual', $employee->source);
        $this->assertSame($officer->id, $employee->created_by);
    }

    public function test_unit_must_belong_to_the_selected_organization(): void
    {
        [, $unitA] = $this->orgWithTwoUnits();
        [$otherOrg] = $this->orgWithTwoUnits();

        $this->actingAs($this->makeUser('it-officer', [$unitA]))
            ->post(route('employees.store'), $this->payload(['organization_id' => $otherOrg->id, 'unit_id' => $unitA->id]))
            ->assertSessionHasErrors('unit_id');

        $this->assertFalse(Employee::withoutGlobalScopes()->where('employee_code', '8001')->exists());
    }

    public function test_cannot_create_employee_in_a_unit_outside_scope(): void
    {
        [, $unitA, $unitB] = $this->orgWithTwoUnits();

        $this->actingAs($this->makeUser('it-officer', [$unitA]))
            ->post(route('employees.store'), $this->payload(['organization_id' => $unitB->organization_id, 'unit_id' => $unitB->id]))
            ->assertSessionHasErrors('unit_id');

        $this->assertFalse(Employee::withoutGlobalScopes()->where('employee_code', '8001')->exists());
    }

    public function test_department_must_belong_to_the_units_organization(): void
    {
        [, $unitA] = $this->orgWithTwoUnits();
        [$otherOrg] = $this->orgWithTwoUnits();
        $foreignDept = Department::factory()->for($otherOrg)->create();

        $this->actingAs($this->makeUser('it-officer', [$unitA]))
            ->post(route('employees.store'), $this->payload(['organization_id' => $unitA->organization_id, 'unit_id' => $unitA->id, 'department_id' => $foreignDept->id]))
            ->assertSessionHasErrors('department_id');
    }

    public function test_duplicate_employee_id_is_rejected(): void
    {
        [, $unitA] = $this->orgWithTwoUnits();
        Employee::factory()->forUnit($unitA)->create(['employee_code' => '8001']);

        $this->actingAs($this->makeUser('it-officer', [$unitA]))
            ->post(route('employees.store'), $this->payload(['organization_id' => $unitA->organization_id, 'unit_id' => $unitA->id]))
            ->assertSessionHasErrors('employee_code');
    }

    public function test_json_create_returns_the_new_employee_for_the_lookup_modal(): void
    {
        [, $unitA] = $this->orgWithTwoUnits();

        $this->actingAs($this->makeUser('it-officer', [$unitA]))
            ->postJson(route('employees.store'), $this->payload(['organization_id' => $unitA->organization_id, 'unit_id' => $unitA->id]))
            ->assertCreated()
            ->assertJson(['employee' => ['employee_code' => '8001', 'name' => 'New Joiner']]);
    }

    public function test_json_create_returns_validation_errors(): void
    {
        [, $unitA] = $this->orgWithTwoUnits();

        $this->actingAs($this->makeUser('it-officer', [$unitA]))
            ->postJson(route('employees.store'), ['employee_code' => 'bad code!'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['employee_code', 'name', 'organization_id', 'unit_id']);
    }

    public function test_employee_from_another_unit_returns_404(): void
    {
        [, $unitA, $unitB] = $this->orgWithTwoUnits();
        $stranger = Employee::factory()->forUnit($unitB)->create();
        $officer = $this->makeUser('it-officer', [$unitA]);

        $this->actingAs($officer)->get(route('employees.show', $stranger))->assertNotFound();
        $this->actingAs($officer)->get(route('employees.edit', $stranger))->assertNotFound();
        $this->actingAs($officer)->put(route('employees.update', $stranger), ['name' => 'Hacked'])->assertNotFound();
    }

    private function updatePayload(Employee $employee, array $overrides = []): array
    {
        return array_merge([
            'employee_code' => $employee->employee_code,
            'name' => $employee->name,
            'organization_id' => $employee->organization_id,
            'unit_id' => $employee->unit_id,
        ], $overrides);
    }

    public function test_update_changes_staff_id_organization_and_unit_and_records_transfer(): void
    {
        [, $unitA] = $this->orgWithTwoUnits();
        [$otherOrg, $otherUnit] = $this->orgWithTwoUnits();
        $employee = Employee::factory()->forUnit($unitA)->create(['employee_code' => '1111']);
        $admin = $this->makeUser('unit-admin', [$unitA, $otherUnit]);

        $this->actingAs($admin)
            ->put(route('employees.update', $employee), $this->updatePayload($employee, [
                'employee_code' => '2222', 'organization_id' => $otherOrg->id, 'unit_id' => $otherUnit->id,
            ]))
            ->assertSessionHasNoErrors()->assertRedirect(route('employees.show', $employee));

        $fresh = $employee->fresh();
        $this->assertSame('2222', $fresh->employee_code);
        $this->assertSame($otherOrg->id, $fresh->organization_id);
        $this->assertSame($otherUnit->id, $fresh->unit_id);
        $this->assertDatabaseHas('employee_transfers', [
            'employee_id' => $employee->id, 'from_unit_id' => $unitA->id, 'to_unit_id' => $otherUnit->id, 'to_organization_id' => $otherOrg->id,
        ]);
    }

    public function test_update_rejects_a_staff_id_used_by_another_employee(): void
    {
        [, $unitA] = $this->orgWithTwoUnits();
        Employee::factory()->forUnit($unitA)->create(['employee_code' => '3333']);
        $employee = Employee::factory()->forUnit($unitA)->create(['employee_code' => '1111']);

        $this->actingAs($this->makeUser('it-officer', [$unitA]))
            ->put(route('employees.update', $employee), $this->updatePayload($employee, ['employee_code' => '3333']))
            ->assertSessionHasErrors('employee_code');

        // Keeping its own code is fine.
        $this->actingAs($this->makeUser('it-officer', [$unitA]))
            ->put(route('employees.update', $employee), $this->updatePayload($employee, ['name' => 'Renamed']))
            ->assertSessionHasNoErrors();
        $this->assertSame('Renamed', $employee->fresh()->name);
    }

    public function test_update_rejects_unit_outside_scope_or_organization(): void
    {
        [$org, $unitA, $unitB] = $this->orgWithTwoUnits();
        [$otherOrg] = $this->orgWithTwoUnits();
        $employee = Employee::factory()->forUnit($unitA)->create();
        $admin = $this->makeUser('unit-admin', [$unitA]);

        $this->actingAs($admin)
            ->put(route('employees.update', $employee), $this->updatePayload($employee, ['unit_id' => $unitB->id]))
            ->assertSessionHasErrors('unit_id');

        $this->actingAs($admin)
            ->put(route('employees.update', $employee), $this->updatePayload($employee, ['organization_id' => $otherOrg->id]))
            ->assertSessionHasErrors('unit_id');

        $this->assertSame($unitA->id, $employee->fresh()->unit_id);
        $this->assertSame($org->id, $employee->fresh()->organization_id);
    }

    public function test_it_officer_can_edit_staff_id_but_not_move_unit(): void
    {
        [, $unitA, $unitB] = $this->orgWithTwoUnits();
        $employee = Employee::factory()->forUnit($unitA)->create(['employee_code' => '1111']);
        $officer = $this->makeUser('it-officer', [$unitA, $unitB]);

        $this->actingAs($officer)
            ->put(route('employees.update', $employee), $this->updatePayload($employee, ['unit_id' => $unitB->id]))
            ->assertSessionHasErrors('unit_id');
        $this->assertSame($unitA->id, $employee->fresh()->unit_id);

        $this->actingAs($officer)
            ->put(route('employees.update', $employee), $this->updatePayload($employee, ['employee_code' => '1112']))
            ->assertSessionHasNoErrors();
        $this->assertSame('1112', $employee->fresh()->employee_code);
    }

    public function test_transfer_moves_employee_and_keeps_history(): void
    {
        [, $unitA, $unitB] = $this->orgWithTwoUnits();
        $employee = Employee::factory()->forUnit($unitA)->create();

        $this->actingAs($this->makeUser('unit-admin', [$unitA, $unitB]))
            ->post(route('employees.transfer', $employee), ['to_unit_id' => $unitB->id, 'effective_date' => '2026-11-01', 'reason' => 'Restructure'])
            ->assertRedirect(route('employees.show', $employee));

        $this->assertSame($unitB->id, $employee->fresh()->unit_id);
        $this->assertDatabaseHas('employee_transfers', ['employee_id' => $employee->id, 'from_unit_id' => $unitA->id, 'to_unit_id' => $unitB->id]);
    }

    public function test_transfer_to_a_unit_outside_scope_is_rejected(): void
    {
        [, $unitA, $unitB] = $this->orgWithTwoUnits();
        $employee = Employee::factory()->forUnit($unitA)->create();

        $this->actingAs($this->makeUser('unit-admin', [$unitA]))
            ->post(route('employees.transfer', $employee), ['to_unit_id' => $unitB->id, 'effective_date' => '2026-11-01'])
            ->assertSessionHasErrors('to_unit_id');
    }

    public function test_transfer_is_blocked_while_employee_holds_devices(): void
    {
        [, $unitA, $unitB] = $this->orgWithTwoUnits();
        $item = HandoverItem::factory()->create();
        $employee = $item->handover->employee;
        $employee->forceFill(['unit_id' => $unitA->id, 'organization_id' => $unitA->organization_id])->save();
        (new DeviceAssignment)->forceFill([
            'device_id' => $item->device_id, 'device_category_id' => $item->device_category_id, 'employee_id' => $employee->id,
            'organization_id' => $unitA->organization_id, 'unit_id' => $unitA->id, 'handover_id' => $item->handover_id,
            'handover_item_id' => $item->id, 'assigned_at' => now()->toDateString(), 'status' => 'active',
        ])->save();

        $this->actingAs($this->makeUser('unit-admin', [$unitA, $unitB]))
            ->post(route('employees.transfer', $employee), ['to_unit_id' => $unitB->id, 'effective_date' => '2026-11-01'])
            ->assertSessionHasErrors('to_unit_id');

        $this->assertSame($unitA->id, $employee->fresh()->unit_id);
    }

    public function test_resignation_requires_end_date_and_is_logged(): void
    {
        [, $unitA] = $this->orgWithTwoUnits();
        $employee = Employee::factory()->forUnit($unitA)->create();
        $admin = $this->makeUser('unit-admin', [$unitA]);

        $this->actingAs($admin)->patch(route('employees.status', $employee), ['status' => 'resigned'])
            ->assertSessionHasErrors('end_date');

        $this->actingAs($admin)->patch(route('employees.status', $employee), ['status' => 'resigned', 'end_date' => '2026-11-30'])
            ->assertRedirect();

        $this->assertSame(EmployeeStatus::Resigned, $employee->fresh()->status);
        $this->assertSame('2026-11-30', $employee->fresh()->end_date->toDateString());
    }

    public function test_it_officer_cannot_transfer(): void
    {
        [, $unitA, $unitB] = $this->orgWithTwoUnits();
        $employee = Employee::factory()->forUnit($unitA)->create();

        $this->actingAs($this->makeUser('it-officer', [$unitA, $unitB]))
            ->post(route('employees.transfer', $employee), ['to_unit_id' => $unitB->id, 'effective_date' => '2026-11-01'])
            ->assertForbidden();
    }

    public function test_index_and_pages_render(): void
    {
        [, $unitA] = $this->orgWithTwoUnits();
        $employee = Employee::factory()->forUnit($unitA)->create(['name' => 'Visible Employee']);
        $admin = $this->makeUser('unit-admin', [$unitA]);

        $this->actingAs($admin)->get(route('employees.index'))->assertOk()->assertSee('Visible Employee');
        $this->actingAs($admin)->get(route('employees.create'))->assertOk();
        $this->actingAs($admin)->get(route('employees.show', $employee))->assertOk();
        $this->actingAs($admin)->get(route('employees.edit', $employee))->assertOk();
    }
}
