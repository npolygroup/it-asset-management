<?php

namespace Tests\Feature\Asset;

use App\Enums\AssetEvent;
use App\Enums\DeviceStatus;
use App\Models\Device;
use App\Models\DeviceCategory;
use App\Models\Organization;
use App\Models\Unit;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class DeviceManagementTest extends TestCase
{
    private Organization $org;

    private Unit $unitA;

    private Unit $unitB;

    private DeviceCategory $laptop;

    protected function setUp(): void
    {
        parent::setUp();
        $this->org = Organization::factory()->create(['code' => '110']);
        $this->unitA = Unit::factory()->for($this->org)->create();
        $this->unitB = Unit::factory()->for($this->org)->create();
        $this->laptop = DeviceCategory::factory()->create(['code' => 'LAP', 'name' => 'Laptop', 'is_serialized' => true, 'has_specs' => true]);
    }

    private function payload(array $overrides = []): array
    {
        return array_merge([
            'device_category_id' => $this->laptop->id,
            'name' => 'Dell Latitude 5440',
            'serial_number' => 'sn-001',
            'unit_id' => $this->unitA->id,
            'condition' => 'new',
            'processor' => 'i5',
        ], $overrides);
    }

    private function officer()
    {
        return $this->makeUser('it-officer', [$this->unitA]);
    }

    public function test_registration_generates_sequential_asset_codes_and_history(): void
    {
        $officer = $this->officer();

        $this->actingAs($officer)->post(route('devices.store'), $this->payload())->assertRedirect();
        $this->actingAs($officer)->post(route('devices.store'), $this->payload(['serial_number' => 'SN-002']))->assertRedirect();

        $codes = Device::orderBy('id')->pluck('asset_code')->all();
        $this->assertSame(['110-LAP-000001', '110-LAP-000002'], $codes);

        $device = Device::where('asset_code', '110-LAP-000001')->first();
        $this->assertSame(DeviceStatus::Available, $device->status);
        $this->assertSame('SN-001', $device->serial_number); // normalised
        $this->assertSame($this->org->id, $device->organization_id);
        $this->assertSame(AssetEvent::Registered, $device->histories()->first()->event);
    }

    public function test_forged_status_organization_and_asset_code_are_ignored(): void
    {
        [$otherOrg] = $this->orgWithTwoUnits();

        $this->actingAs($this->officer())->post(route('devices.store'), $this->payload([
            'status' => 'assigned', 'organization_id' => $otherOrg->id, 'asset_code' => 'HACK-1', 'current_employee_id' => 1,
        ]))->assertRedirect();

        $device = Device::firstOrFail();
        $this->assertSame(DeviceStatus::Available, $device->status);
        $this->assertSame($this->org->id, $device->organization_id);
        $this->assertSame('110-LAP-000001', $device->asset_code);
        $this->assertNull($device->current_employee_id);
    }

    public function test_cannot_register_into_a_unit_outside_scope(): void
    {
        $this->actingAs($this->officer())->post(route('devices.store'), $this->payload(['unit_id' => $this->unitB->id]))
            ->assertSessionHasErrors('unit_id');
        $this->assertSame(0, Device::withoutGlobalScopes()->count());
    }

    public function test_quantity_category_cannot_be_registered_as_device(): void
    {
        $bag = DeviceCategory::factory()->create(['code' => 'LBG', 'is_serialized' => false]);

        $this->actingAs($this->officer())->post(route('devices.store'), $this->payload(['device_category_id' => $bag->id]))
            ->assertSessionHasErrors('device_category_id');
    }

    public function test_serial_number_must_be_unique(): void
    {
        Device::factory()->forUnit($this->unitB)->create(['serial_number' => 'SN-001']);

        $this->actingAs($this->officer())->post(route('devices.store'), $this->payload())
            ->assertSessionHasErrors('serial_number');
    }

    public function test_device_of_another_unit_returns_404(): void
    {
        $foreign = Device::factory()->forUnit($this->unitB)->create();
        $officer = $this->officer();

        $this->actingAs($officer)->get(route('devices.show', $foreign))->assertNotFound();
        $this->actingAs($officer)->get(route('devices.edit', $foreign))->assertNotFound();
        $this->actingAs($officer)->patch(route('devices.status', $foreign), ['status' => 'lost', 'reason' => 'x'])->assertNotFound();
    }

    public function test_index_lists_only_scoped_devices(): void
    {
        Device::factory()->forUnit($this->unitA)->create(['name' => 'Mine Laptop']);
        Device::factory()->forUnit($this->unitB)->create(['name' => 'Foreign Laptop']);

        $this->actingAs($this->officer())->get(route('devices.index'))
            ->assertOk()->assertSee('Mine Laptop')->assertDontSee('Foreign Laptop');
    }

    public function test_moving_unit_records_transfer_and_is_blocked_while_assigned(): void
    {
        $device = Device::factory()->forUnit($this->unitA)->create(['device_category_id' => $this->laptop->id]);
        $admin = $this->makeUser('unit-admin', [$this->unitA, $this->unitB]);
        $data = ['name' => $device->name, 'unit_id' => $this->unitB->id, 'condition' => 'good'];

        $this->actingAs($admin)->put(route('devices.update', $device), $data)->assertRedirect();
        $this->assertSame($this->unitB->id, $device->fresh()->unit_id);
        $this->assertTrue($device->histories()->where('event', AssetEvent::Transferred)->exists());

        $device->forceFill(['status' => DeviceStatus::Assigned])->save();
        $this->actingAs($admin)->put(route('devices.update', $device), array_merge($data, ['unit_id' => $this->unitA->id]))
            ->assertSessionHasErrors('unit_id');
    }

    public function test_device_photo_is_private_and_scoped(): void
    {
        Storage::fake('local');
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==');

        $this->actingAs($this->officer())->post(route('devices.store'), $this->payload([
            'image' => UploadedFile::fake()->createWithContent('photo.png', $png),
        ]))->assertRedirect();

        $attachment = Device::firstOrFail()->attachments()->firstOrFail();
        Storage::disk('local')->assertExists($attachment->path);
        $this->assertStringStartsWith('attachments/device/', $attachment->path);

        $this->actingAs($this->officer())->get(route('attachments.show', $attachment))->assertOk();
        $this->actingAs($this->makeUser('it-officer', [$this->unitB]))->get(route('attachments.show', $attachment))->assertNotFound();
    }

    public function test_script_disguised_as_image_is_rejected(): void
    {
        Storage::fake('local');

        // A real temp file (not UploadedFile::fake(), which reports its type from the name)
        // so the type is detected from the content, exactly like a browser upload.
        @mkdir(storage_path('framework/testing'), 0777, true);
        $tmp = storage_path('framework/testing/disguised-'.uniqid().'.png');
        // Harmless PHP (a real web-shell pattern gets the file locked by antivirus on Windows).
        file_put_contents($tmp, "<?php echo 'not an image'; ?>");
        $this->beforeApplicationDestroyed(fn () => @unlink($tmp));
        $upload = new UploadedFile($tmp, 'photo.png', 'image/png', null, true);

        $this->actingAs($this->officer())->post(route('devices.store'), $this->payload(['image' => $upload]))
            ->assertSessionHasErrors('image');
        $this->assertSame(0, Device::withoutGlobalScopes()->count());
    }

    public function test_device_with_history_cannot_be_deleted_but_a_mistaken_one_can(): void
    {
        $admin = $this->makeUser('super-admin');
        $clean = Device::factory()->forUnit($this->unitA)->create();
        $used = Device::factory()->forUnit($this->unitA)->create();
        \App\Models\HandoverItem::factory()->create(['device_id' => $used->id]);

        $this->actingAs($admin)->delete(route('devices.destroy', $used))->assertSessionHasErrors('device');
        $this->assertNotSoftDeleted($used);

        $this->actingAs($admin)->delete(route('devices.destroy', $clean))->assertRedirect(route('devices.index'));
        $this->assertSoftDeleted($clean);
    }

    public function test_pages_render(): void
    {
        $device = Device::factory()->forUnit($this->unitA)->create(['device_category_id' => $this->laptop->id]);
        $officer = $this->officer();

        foreach ([route('devices.index'), route('devices.create'), route('devices.show', $device), route('devices.edit', $device),
            route('devices.index', ['status' => 'available', 'warranty' => 'expiring'])] as $url) {
            $this->actingAs($officer)->get($url)->assertOk();
        }
    }
}
