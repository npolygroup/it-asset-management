<?php

namespace Tests\Feature\Master;

use App\Models\Department;
use App\Models\Employee;
use Tests\TestCase;

/** Endpoints behind the global employee create/edit modal, and list paging. */
class EmployeeModalTest extends TestCase
{
    public function test_form_options_are_scoped_to_the_users_units(): void
    {
        [$org, $unitA, $unitB] = $this->orgWithTwoUnits();
        [$otherOrg, $foreignUnit] = $this->orgWithTwoUnits();
        Department::factory()->for($org)->create(['name' => 'Own Dept']);
        Department::factory()->for($otherOrg)->create(['name' => 'Foreign Dept']);
        Employee::factory()->forUnit($unitA)->create(['name' => 'Visible Manager']);
        Employee::factory()->forUnit($foreignUnit)->create(['name' => 'Hidden Manager']);

        $json = $this->actingAs($this->makeUser('it-officer', [$unitA]))
            ->getJson(route('employees.form-options'))->assertOk()->json();

        $this->assertSame([$unitA->id], array_column($json['units'], 'id'));
        $this->assertSame(['Own Dept'], array_column($json['departments'], 'name'));
        $this->assertStringContainsString('Visible Manager', implode(',', array_column($json['managers'], 'label')));
        $this->assertStringNotContainsString('Hidden Manager', implode(',', array_column($json['managers'], 'label')));
    }

    public function test_form_options_need_employee_permissions(): void
    {
        $this->actingAs($this->makeUser('report-viewer'))->getJson(route('employees.form-options'))->assertForbidden();
    }

    public function test_edit_returns_json_for_the_modal_and_update_accepts_json(): void
    {
        [, $unit] = $this->orgWithTwoUnits();
        $employee = Employee::factory()->forUnit($unit)->create(['employee_code' => '9100', 'name' => 'Old Name']);
        $officer = $this->makeUser('it-officer', [$unit]);

        $data = $this->actingAs($officer)->getJson(route('employees.edit', $employee))->assertOk()->json();
        $this->assertSame('9100', $data['fields']['employee_code']);
        $this->assertSame($unit->id, $data['fields']['unit_id']);
        $this->assertSame($unit->organization_id, $data['fields']['organization_id']);
        $this->assertFalse($data['can_change_unit']); // IT officers can't transfer

        $this->actingAs($officer)->putJson($data['update_url'], array_merge($data['fields'], ['name' => 'New Name', 'mobile' => '01711111111', 'pabx' => '305', 'employee_code' => '9101']))
            ->assertOk()->assertJsonPath('employee.name', 'New Name')->assertJsonPath('employee.employee_code', '9101');
        $this->assertSame('305', $employee->fresh()->pabx);

        $this->actingAs($officer)->putJson($data['update_url'], ['name' => 'X', 'employee_code' => 'bad code!'])
            ->assertUnprocessable()->assertJsonValidationErrors(['employee_code', 'organization_id', 'unit_id']);
    }

    public function test_form_options_list_the_organizations_of_visible_units(): void
    {
        [$org, $unitA] = $this->orgWithTwoUnits();
        $this->orgWithTwoUnits();

        $json = $this->actingAs($this->makeUser('it-officer', [$unitA]))
            ->getJson(route('employees.form-options'))->assertOk()->json();

        $this->assertSame([$org->id], array_column($json['organizations'], 'id'));
    }

    public function test_edit_json_for_an_employee_of_another_unit_is_404(): void
    {
        [, $unitA, $unitB] = $this->orgWithTwoUnits();
        $foreign = Employee::factory()->forUnit($unitB)->create();

        $this->actingAs($this->makeUser('it-officer', [$unitA]))->getJson(route('employees.edit', $foreign))->assertNotFound();
    }

    public function test_layout_includes_the_global_modal_only_for_employee_editors(): void
    {
        [, $unit] = $this->orgWithTwoUnits();

        $this->actingAs($this->makeUser('it-officer', [$unit]))->get(route('dashboard'))
            ->assertOk()->assertSee('employee-modal-title', false);
        $this->actingAs($this->makeUser('report-viewer', [$unit]))->get(route('dashboard'))
            ->assertOk()->assertDontSee('employee-modal-title', false);
    }

    public function test_per_page_is_honoured_and_limited_to_allowed_values(): void
    {
        [, $unit] = $this->orgWithTwoUnits();
        Employee::factory()->forUnit($unit)->count(12)->create();
        $officer = $this->makeUser('it-officer', [$unit]);

        $this->actingAs($officer)->get(route('employees.index', ['per_page' => 10]))
            ->assertOk()->assertSee('Showing')->assertSee('1–10', false)->assertSee('12');
        // Unsupported values fall back to the default (20 → all 12 on one page).
        $this->actingAs($officer)->get(route('employees.index', ['per_page' => 5000]))
            ->assertOk()->assertSee('1–12', false);
    }
}
