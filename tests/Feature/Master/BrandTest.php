<?php

namespace Tests\Feature\Master;

use App\Models\Brand;
use App\Models\Device;
use App\Models\DeviceCategory;
use App\Models\Organization;
use App\Models\Unit;
use Tests\TestCase;

class BrandTest extends TestCase
{
    public function test_brand_crud_through_modal_endpoints(): void
    {
        $admin = $this->makeUser('super-admin');

        $this->actingAs($admin)->postJson(route('brands.store'), ['name' => '  Dell ', 'is_active' => '1'])->assertCreated();
        $brand = Brand::where('name', 'Dell')->firstOrFail();

        $this->actingAs($admin)->postJson(route('brands.store'), ['name' => 'Dell', 'is_active' => '1'])
            ->assertUnprocessable()->assertJsonValidationErrors('name');

        $data = $this->actingAs($admin)->getJson(route('brands.edit', $brand))->assertOk()->json();
        $this->assertSame('Dell', $data['fields']['name']);

        $this->actingAs($admin)->postJson($data['update_url'], ['_method' => 'PUT', 'name' => 'Dell Technologies', 'is_active' => '0'])->assertOk();
        $this->assertFalse($brand->fresh()->is_active);

        $this->actingAs($admin)->get(route('brands.index'))->assertOk()
            ->assertSee('Dell Technologies')->assertSee('brand-modal-form', false);
    }

    public function test_brand_used_by_a_device_cannot_be_deleted(): void
    {
        $admin = $this->makeUser('super-admin');
        $brand = Brand::factory()->create();
        Device::factory()->create(['brand_id' => $brand->id]);
        $unused = Brand::factory()->create();

        $this->actingAs($admin)->delete(route('brands.destroy', $brand))->assertSessionHas('error');
        $this->assertModelExists($brand);

        $this->actingAs($admin)->delete(route('brands.destroy', $unused))->assertRedirect(route('brands.index'));
        $this->assertModelMissing($unused);
    }

    public function test_device_registration_uses_brand_dropdown(): void
    {
        $org = Organization::factory()->create(['code' => '110']);
        $unit = Unit::factory()->for($org)->create();
        $category = DeviceCategory::factory()->create(['code' => 'LAP', 'is_serialized' => true]);
        $active = Brand::factory()->create(['name' => 'Lenovo']);
        Brand::factory()->create(['name' => 'RetiredBrand', 'is_active' => false]);
        $officer = $this->makeUser('it-officer', [$unit]);

        $this->actingAs($officer)->get(route('devices.create'))->assertOk()
            ->assertSee('name="brand_id"', false)->assertSee('Lenovo')->assertDontSee('RetiredBrand');

        $payload = ['device_category_id' => $category->id, 'name' => 'ThinkPad', 'unit_id' => $unit->id, 'condition' => 'new'];

        $this->actingAs($officer)->post(route('devices.store'), $payload + ['brand_id' => 999999])->assertSessionHasErrors('brand_id');

        $this->actingAs($officer)->post(route('devices.store'), $payload + ['brand_id' => $active->id])->assertRedirect();
        $device = Device::firstOrFail();
        $this->assertSame($active->id, $device->brand_id);

        $this->actingAs($officer)->get(route('devices.show', $device))->assertOk()->assertSee('Lenovo');
        $this->actingAs($officer)->get(route('devices.index', ['search' => 'Lenov']))->assertOk()->assertSee($device->asset_code);
    }

    public function test_officer_without_setup_permission_cannot_manage_brands(): void
    {
        $org = Organization::factory()->create();
        $unit = Unit::factory()->for($org)->create();
        $officer = $this->makeUser('it-officer', [$unit]);

        if ($officer->can('device-category.manage')) {
            $this->markTestSkipped('it-officer has setup permission in this configuration.');
        }

        $this->actingAs($officer)->get(route('brands.index'))->assertForbidden();
        $this->actingAs($officer)->post(route('brands.store'), ['name' => 'X'])->assertForbidden();
    }
}
