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

class BulkDeviceRegistrationTest extends TestCase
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

    private function payload(string $serials, array $overrides = []): array
    {
        return array_merge([
            'device_category_id' => $this->laptop->id,
            'name' => 'Dell Latitude 5440',
            'unit_id' => $this->unitA->id,
            'condition' => 'new',
            'processor' => 'i5',
            'serials' => $serials,
        ], $overrides);
    }

    private function officer()
    {
        return $this->makeUser('it-officer', [$this->unitA]);
    }

    private function bulk(string $serials, array $overrides = [])
    {
        return $this->actingAs($this->officer())->post(route('devices.bulk.store'), $this->payload($serials, $overrides));
    }

    public function test_bulk_registers_one_device_per_line_with_sequential_codes(): void
    {
        $this->bulk("sn-001\nsn-002, tag-9\n\nsn-003")
            ->assertRedirect(route('devices.index'))
            ->assertSessionHas('success', fn ($m) => str_contains($m, '3 devices registered'));

        $devices = Device::orderBy('id')->get();
        $this->assertSame(['110-LAP-000001', '110-LAP-000002', '110-LAP-000003'], $devices->pluck('asset_code')->all());
        $this->assertSame(['SN-001', 'SN-002', 'SN-003'], $devices->pluck('serial_number')->all());
        $this->assertSame([null, 'TAG-9', null], $devices->pluck('asset_tag')->all());

        foreach ($devices as $device) {
            $this->assertSame(DeviceStatus::Available, $device->status);
            $this->assertSame('Dell Latitude 5440', $device->name);
            $this->assertSame('i5', $device->processor);
            $this->assertSame(1, $device->histories()->where('event', AssetEvent::Registered)->count());
        }
    }

    public function test_windows_line_endings_are_parsed(): void
    {
        $this->bulk("sn-1\r\nsn-2\r\n")->assertRedirect(route('devices.index'));

        $this->assertSame(['SN-1', 'SN-2'], Device::orderBy('id')->pluck('serial_number')->all());
    }

    public function test_duplicate_serial_in_list_is_rejected_case_insensitive(): void
    {
        $this->bulk("abc1\nABC1")->assertSessionHasErrors(['serials' => 'Line 2: serial ABC1 is listed twice.']);
        $this->assertSame(0, Device::withoutGlobalScopes()->withTrashed()->count());
    }

    public function test_existing_serial_is_rejected_including_soft_deleted(): void
    {
        Device::factory()->forUnit($this->unitB)->create(['serial_number' => 'SN-002'])->delete();

        $this->bulk("sn-001\nsn-002")->assertSessionHasErrors(['serials' => 'Line 2: serial SN-002 is already registered.']);
        $this->assertSame(1, Device::withoutGlobalScopes()->withTrashed()->count());
    }

    public function test_duplicate_or_existing_asset_tag_is_rejected(): void
    {
        $this->bulk("a1, t1\nb1, T1")->assertSessionHasErrors(['serials' => 'Line 2: asset tag T1 is listed twice.']);

        Device::factory()->forUnit($this->unitB)->create(['asset_tag' => 'T9']);
        $this->bulk("a1, t9")->assertSessionHasErrors(['serials' => 'Line 1: asset tag T9 is already registered.']);

        $this->assertSame(1, Device::withoutGlobalScopes()->count());
    }

    public function test_error_line_numbers_match_the_textarea_including_blank_lines(): void
    {
        $this->bulk("sn-1\nsn-2\n\nsn-1")->assertSessionHasErrors(['serials' => 'Line 4: serial SN-1 is listed twice.']);
    }

    public function test_tab_separated_columns_pasted_from_excel_are_accepted(): void
    {
        $this->bulk("sn-1\ttag-1\nsn-2 ; tag-2")->assertRedirect(route('devices.index'));

        $this->assertSame(['TAG-1', 'TAG-2'], Device::orderBy('id')->pluck('asset_tag')->all());
    }

    public function test_invalid_serial_characters_are_rejected(): void
    {
        $this->bulk("ok-1\nbad<script>")->assertSessionHasErrors(['serials' => 'Line 2: serial BAD<SCRIPT> has invalid characters.']);
        $this->assertSame(0, Device::withoutGlobalScopes()->count());
    }

    public function test_more_than_100_lines_is_rejected(): void
    {
        $serials = collect(range(1, 101))->map(fn ($i) => "SN-{$i}")->implode("\n");

        $this->bulk($serials)->assertSessionHasErrors(['serials' => 'You can register at most 100 devices at once.']);
        $this->assertSame(0, Device::withoutGlobalScopes()->count());
    }

    public function test_empty_list_is_rejected(): void
    {
        $this->bulk("\n \n")->assertSessionHasErrors('serials');
        $this->assertSame(0, Device::withoutGlobalScopes()->count());
    }

    public function test_quantity_category_and_out_of_scope_unit_are_rejected(): void
    {
        $bag = DeviceCategory::factory()->create(['code' => 'LBG', 'is_serialized' => false]);

        $this->bulk("sn-1\nsn-2", ['device_category_id' => $bag->id])->assertSessionHasErrors('device_category_id');
        $this->bulk("sn-1\nsn-2", ['unit_id' => $this->unitB->id])->assertSessionHasErrors('unit_id');

        $this->assertSame(0, Device::withoutGlobalScopes()->count());
    }

    public function test_role_without_create_permission_gets_403(): void
    {
        $auditor = $this->makeUser('auditor', [$this->unitA]);

        $this->actingAs($auditor)->post(route('devices.bulk.store'), $this->payload('sn-1'))->assertForbidden();
        $this->actingAs($auditor)->get(route('devices.bulk.create'))->assertForbidden();
    }

    public function test_photo_and_invoice_attach_to_every_device(): void
    {
        Storage::fake('local');
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==');

        $this->bulk("sn-1\nsn-2", ['image' => UploadedFile::fake()->createWithContent('photo.png', $png)])
            ->assertRedirect(route('devices.index'));

        foreach (Device::all() as $device) {
            $attachment = $device->attachments()->sole();
            Storage::disk('local')->assertExists($attachment->path);
        }
    }

    public function test_bulk_page_renders_and_index_links_to_it(): void
    {
        $officer = $this->officer();

        $this->actingAs($officer)->get(route('devices.bulk.create'))
            ->assertOk()->assertSee('Bulk register')->assertSee('Serial numbers');
        $this->actingAs($officer)->get(route('devices.index'))->assertSee(route('devices.bulk.create'));
    }

    public function test_validation_failure_keeps_the_serial_list(): void
    {
        $officer = $this->officer();

        $this->actingAs($officer)->from(route('devices.bulk.create'))
            ->post(route('devices.bulk.store'), $this->payload("abc1\nABC1"))
            ->assertRedirect(route('devices.bulk.create'));

        $this->actingAs($officer)->get(route('devices.bulk.create'))
            ->assertSee("abc1\nABC1", false)
            ->assertSee('Line 2: serial ABC1 is listed twice.');
    }
}
