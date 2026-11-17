<?php

namespace Tests\Feature\Master;

use App\Models\Department;
use App\Models\Device;
use App\Models\DeviceAccessory;
use App\Models\DeviceCategory;
use App\Models\Organization;
use App\Models\Supplier;
use App\Models\Unit;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** JSON endpoints behind the Setup create/edit modals, and the list pages hosting them. */
class SetupModalsTest extends TestCase
{
    private function admin()
    {
        return $this->makeUser('super-admin');
    }

    public function test_organization_create_with_logo_and_edit_through_modal(): void
    {
        Storage::fake('public');
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==');

        $this->actingAs($this->admin())->post(route('organizations.store'), [
            'code' => 'nfa', 'name' => 'Modal Org', 'is_active' => '1', 'logo' => UploadedFile::fake()->createWithContent('logo.png', $png),
        ], ['Accept' => 'application/json'])->assertCreated()->assertJsonPath('redirect', route('organizations.index'));

        $org = Organization::where('code', 'NFA')->firstOrFail();
        Storage::disk('public')->assertExists($org->logo_path);

        $data = $this->actingAs($this->admin())->getJson(route('organizations.edit', $org))->assertOk()->json();
        $this->assertSame('Modal Org', $data['fields']['name']);

        $this->actingAs($this->admin())->postJson($data['update_url'], ['_method' => 'PUT', 'code' => 'NFA', 'name' => 'Renamed Org', 'is_active' => '0'])
            ->assertOk();
        $this->assertFalse($org->fresh()->is_active);
    }

    public function test_unit_and_department_modals_respect_scope(): void
    {
        [$org, $unit] = $this->orgWithTwoUnits();
        [$otherOrg] = $this->orgWithTwoUnits();
        $orgAdmin = $this->makeUser('organization-admin', organizations: [$org]);

        $this->actingAs($orgAdmin)->postJson(route('units.store'), ['organization_id' => $org->id, 'code' => 'x9', 'name' => 'Modal Unit', 'type' => 'factory', 'is_active' => '1'])
            ->assertCreated();
        $this->actingAs($orgAdmin)->postJson(route('units.store'), ['organization_id' => $otherOrg->id, 'code' => 'Z1', 'name' => 'Nope', 'type' => 'unit'])
            ->assertUnprocessable()->assertJsonValidationErrors('organization_id');

        $this->actingAs($orgAdmin)->getJson(route('units.edit', $unit))->assertOk()->assertJsonPath('organization', $org->name);

        $dept = Department::factory()->for($org)->create();
        $data = $this->actingAs($orgAdmin)->getJson(route('departments.edit', $dept))->assertOk()->json();
        $this->actingAs($orgAdmin)->postJson($data['update_url'], ['_method' => 'PUT', 'code' => $dept->code, 'name' => 'Modal Dept', 'is_active' => '1'])->assertOk();
        $this->assertSame('Modal Dept', $dept->fresh()->name);

        $foreignDept = Department::factory()->for($otherOrg)->create();
        $this->actingAs($orgAdmin)->getJson(route('departments.edit', $foreignDept))->assertNotFound();
    }

    public function test_category_supplier_and_accessory_modals(): void
    {
        [, $unit] = $this->orgWithTwoUnits();
        $manager = $this->makeUser('it-manager', [$unit]);

        $this->actingAs($manager)->postJson(route('device-categories.store'), ['code' => 'tst', 'name' => 'Test Cat', 'is_serialized' => '1', 'is_active' => '1'])
            ->assertCreated();
        $category = DeviceCategory::where('code', 'TST')->firstOrFail();
        Device::factory()->forUnit($unit)->create(['device_category_id' => $category->id]);

        $this->actingAs($manager)->getJson(route('device-categories.edit', $category))->assertOk()->assertJsonPath('in_use', true);
        $this->actingAs($manager)->putJson(route('device-categories.update', $category), ['code' => 'TST', 'name' => 'Test Cat', 'is_serialized' => '0', 'is_active' => '1'])
            ->assertUnprocessable()->assertJsonValidationErrors('is_serialized');

        $this->actingAs($manager)->postJson(route('suppliers.store'), ['name' => 'Modal Supplier', 'is_active' => '1'])->assertCreated();
        $supplier = Supplier::where('name', 'Modal Supplier')->firstOrFail();
        $this->actingAs($manager)->getJson(route('suppliers.edit', $supplier))->assertOk()->assertJsonPath('fields.name', 'Modal Supplier');

        $this->actingAs($manager)->postJson(route('accessories.store'), ['name' => 'Modal Cable', 'is_active' => '1'])->assertCreated();
        $accessory = DeviceAccessory::where('name', 'Modal Cable')->firstOrFail();
        $this->actingAs($manager)->putJson(route('accessories.update', $accessory), ['name' => 'Modal Cable 2', 'is_active' => '0'])->assertOk();
        $this->assertFalse($accessory->fresh()->is_active);

        // Without JSON the accessory edit URL simply goes back to the list.
        $this->actingAs($manager)->get(route('accessories.edit', $accessory))->assertRedirect(route('accessories.index'));
    }

    public function test_setup_pages_host_modals_and_action_menus(): void
    {
        $admin = $this->admin();
        [$org] = $this->orgWithTwoUnits();
        Department::factory()->for($org)->create();
        DeviceCategory::factory()->create();
        Supplier::factory()->create();
        DeviceAccessory::create(['name' => 'Charger', 'is_active' => true]);

        foreach ([
            'organizations.index' => 'organization-modal-form', 'units.index' => 'unit-modal-form',
            'departments.index' => 'department-modal-form', 'device-categories.index' => 'category-modal-form',
            'suppliers.index' => 'supplier-modal-form', 'accessories.index' => 'accessory-modal-form',
        ] as $route => $formId) {
            $this->actingAs($admin)->get(route($route))->assertOk()
                ->assertSee($formId, false)->assertSee('x-data="rowMenu"', false)->assertSee('>Action</th>', false);
        }
    }
}
