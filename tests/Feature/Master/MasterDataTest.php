<?php

namespace Tests\Feature\Master;

use App\Models\Department;
use App\Models\Device;
use App\Models\DeviceCategory;
use App\Models\Organization;
use App\Models\Supplier;
use App\Models\Unit;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class MasterDataTest extends TestCase
{
    // ---- Organizations ------------------------------------------------------

    public function test_super_admin_creates_organization_with_logo(): void
    {
        Storage::fake('public');

        $this->actingAs($this->makeUser('super-admin'))->post(route('organizations.store'), [
            'code' => 'npx', 'name' => 'New Polymer X', 'is_active' => '1',
            // A real 1x1 PNG (UploadedFile::fake()->image() needs the GD extension).
            'logo' => UploadedFile::fake()->createWithContent('logo.png', base64_decode(
                'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg=='
            )),
        ])->assertRedirect(route('organizations.index'));

        $org = Organization::where('code', 'NPX')->firstOrFail();
        Storage::disk('public')->assertExists($org->logo_path);
    }

    public function test_svg_logo_is_rejected(): void
    {
        $this->actingAs($this->makeUser('super-admin'))->post(route('organizations.store'), [
            'code' => 'SVG', 'name' => 'Svg Co',
            'logo' => UploadedFile::fake()->createWithContent('logo.svg', '<svg onload="alert(1)"></svg>'),
        ])->assertSessionHasErrors('logo');
    }

    public function test_only_super_admin_manages_organizations(): void
    {
        [$org] = $this->orgWithTwoUnits();

        $this->actingAs($this->makeUser('organization-admin', organizations: [$org]))
            ->get(route('organizations.index'))->assertForbidden();
    }

    // ---- Units --------------------------------------------------------------

    public function test_org_admin_creates_unit_only_in_own_organization(): void
    {
        [$org] = $this->orgWithTwoUnits();
        [$otherOrg] = $this->orgWithTwoUnits();
        $orgAdmin = $this->makeUser('organization-admin', organizations: [$org]);

        $this->actingAs($orgAdmin)->post(route('units.store'), [
            'organization_id' => $org->id, 'code' => 'f9', 'name' => 'Factory 9', 'type' => 'factory', 'is_active' => '1',
        ])->assertRedirect(route('units.index'));
        $this->assertTrue(Unit::where('organization_id', $org->id)->where('code', 'F9')->exists());

        $this->actingAs($orgAdmin)->post(route('units.store'), [
            'organization_id' => $otherOrg->id, 'code' => 'X1', 'name' => 'Sneaky', 'type' => 'unit',
        ])->assertSessionHasErrors('organization_id');
    }

    public function test_unit_code_is_unique_within_organization(): void
    {
        [$org, $unitA] = $this->orgWithTwoUnits();

        $this->actingAs($this->makeUser('super-admin'))->post(route('units.store'), [
            'organization_id' => $org->id, 'code' => $unitA->code, 'name' => 'Dup', 'type' => 'unit',
        ])->assertSessionHasErrors('code');
    }

    public function test_unit_admin_cannot_manage_units_or_edit_other_org_units(): void
    {
        [$org, $unitA] = $this->orgWithTwoUnits();
        [, $foreignUnit] = $this->orgWithTwoUnits();

        $this->actingAs($this->makeUser('unit-admin', [$unitA]))->get(route('units.index'))->assertForbidden();
        $this->actingAs($this->makeUser('organization-admin', organizations: [$org]))
            ->get(route('units.edit', $foreignUnit))->assertForbidden();
    }

    // ---- Departments -------------------------------------------------------

    public function test_department_for_an_organization_outside_scope_is_rejected(): void
    {
        [, $unitA] = $this->orgWithTwoUnits();
        [$otherOrg] = $this->orgWithTwoUnits();

        $this->actingAs($this->makeUser('unit-admin', [$unitA]))->post(route('departments.store'), [
            'organization_id' => $otherOrg->id, 'code' => 'FIN', 'name' => 'Finance',
        ])->assertSessionHasErrors('organization_id');
    }

    public function test_department_of_another_organization_returns_404(): void
    {
        [, $unitA] = $this->orgWithTwoUnits();
        [$otherOrg] = $this->orgWithTwoUnits();
        $foreign = Department::factory()->for($otherOrg)->create();

        $this->actingAs($this->makeUser('unit-admin', [$unitA]))->get(route('departments.edit', $foreign))->assertNotFound();
    }

    public function test_department_in_use_cannot_be_deleted(): void
    {
        [$org, $unitA] = $this->orgWithTwoUnits();
        $dept = Department::factory()->for($org)->create();
        \App\Models\Employee::factory()->forUnit($unitA)->create(['department_id' => $dept->id]);

        $this->actingAs($this->makeUser('unit-admin', [$unitA]))->delete(route('departments.destroy', $dept))
            ->assertSessionHas('error');
        $this->assertModelExists($dept);
    }

    // ---- Categories / suppliers / accessories ------------------------------------

    public function test_category_tracking_type_cannot_change_once_in_use(): void
    {
        [, $unitA] = $this->orgWithTwoUnits();
        $category = DeviceCategory::factory()->create(['code' => 'LAP', 'name' => 'Laptop', 'is_serialized' => true]);
        Device::factory()->forUnit($unitA)->create(['device_category_id' => $category->id]);

        $this->actingAs($this->makeUser('it-manager', [$unitA]))->put(route('device-categories.update', $category), [
            'code' => 'LAP', 'name' => 'Laptop', 'is_serialized' => '0', 'is_active' => '1',
        ])->assertSessionHasErrors('is_serialized');
    }

    public function test_category_code_must_be_unique_and_alphanumeric(): void
    {
        DeviceCategory::factory()->create(['code' => 'LAP']);
        $manager = $this->makeUser('it-manager');

        $this->actingAs($manager)->post(route('device-categories.store'), ['code' => 'lap', 'name' => 'Laptop 2'])
            ->assertSessionHasErrors('code');
        $this->actingAs($manager)->post(route('device-categories.store'), ['code' => 'L-1', 'name' => 'Bad'])
            ->assertSessionHasErrors('code');
    }

    public function test_supplier_in_use_cannot_be_deleted(): void
    {
        [, $unitA] = $this->orgWithTwoUnits();
        $supplier = Supplier::factory()->create();
        Device::factory()->forUnit($unitA)->create(['supplier_id' => $supplier->id]);

        $this->actingAs($this->makeUser('it-manager', [$unitA]))->delete(route('suppliers.destroy', $supplier))
            ->assertSessionHas('error');
        $this->assertModelExists($supplier);
    }

    public function test_it_officer_cannot_manage_categories(): void
    {
        $this->actingAs($this->makeUser('it-officer'))->get(route('device-categories.index'))->assertForbidden();
        $this->actingAs($this->makeUser('it-officer'))->get(route('suppliers.index'))->assertForbidden();
    }

    public function test_master_pages_render_for_super_admin(): void
    {
        $admin = $this->makeUser('super-admin');
        [$org, $unit] = $this->orgWithTwoUnits();
        $dept = Department::factory()->for($org)->create();
        $category = DeviceCategory::factory()->create();
        $supplier = Supplier::factory()->create();

        foreach ([
            route('organizations.index'), route('organizations.create'), route('organizations.edit', $org),
            route('units.index'), route('units.create'), route('units.edit', $unit),
            route('departments.index'), route('departments.create'), route('departments.edit', $dept),
            route('device-categories.index'), route('device-categories.create'), route('device-categories.edit', $category),
            route('suppliers.index'), route('suppliers.create'), route('suppliers.edit', $supplier),
            route('accessories.index'), route('admin.users.create'),
        ] as $url) {
            $this->actingAs($admin)->get($url)->assertOk();
        }
    }
}
