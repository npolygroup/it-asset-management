<?php

namespace Tests\Feature\Asset;

use App\Enums\AssetEvent;
use App\Enums\DeviceStatus;
use App\Models\Device;
use Tests\TestCase;

class DeviceStatusTest extends TestCase
{
    public function test_available_device_can_be_marked_lost_with_history(): void
    {
        [, $unit] = $this->orgWithTwoUnits();
        $device = Device::factory()->forUnit($unit)->create();

        $this->actingAs($this->makeUser('it-manager', [$unit]))
            ->patch(route('devices.status', $device), ['status' => 'lost', 'reason' => 'Left in taxi'])
            ->assertRedirect();

        $this->assertSame(DeviceStatus::Lost, $device->fresh()->status);
        $history = $device->histories()->latest('id')->first();
        $this->assertSame(AssetEvent::Lost, $history->event);
        $this->assertSame(DeviceStatus::Available, $history->from_status);
    }

    public function test_assigned_or_under_maintenance_devices_cannot_be_changed_manually(): void
    {
        [, $unit] = $this->orgWithTwoUnits();
        $manager = $this->makeUser('it-manager', [$unit]);

        foreach ([DeviceStatus::Assigned, DeviceStatus::UnderMaintenance] as $status) {
            $device = Device::factory()->forUnit($unit)->create(['status' => $status]);
            $this->actingAs($manager)->patch(route('devices.status', $device), ['status' => 'lost', 'reason' => 'x'])->assertForbidden();
            $this->assertSame($status, $device->fresh()->status);
        }
    }

    public function test_disposed_is_terminal_and_cannot_be_edited(): void
    {
        [, $unit] = $this->orgWithTwoUnits();
        $device = Device::factory()->forUnit($unit)->create(['status' => DeviceStatus::Disposed]);
        $admin = $this->makeUser('super-admin');

        $this->actingAs($admin)->patch(route('devices.status', $device), ['status' => 'available', 'reason' => 'x'])->assertForbidden();
        $this->actingAs($admin)->get(route('devices.edit', $device))->assertForbidden();
    }

    public function test_retire_and_dispose_need_their_own_permissions(): void
    {
        [, $unit] = $this->orgWithTwoUnits();
        $device = Device::factory()->forUnit($unit)->create();
        $unitAdmin = $this->makeUser('unit-admin', [$unit]); // has change-status, not retire

        $this->actingAs($unitAdmin)->patch(route('devices.status', $device), ['status' => 'retired', 'reason' => 'Old'])->assertForbidden();
        $this->actingAs($unitAdmin)->patch(route('devices.status', $device), ['status' => 'damaged', 'reason' => 'Dropped'])->assertRedirect();

        $manager = $this->makeUser('it-manager', [$unit]);
        $this->actingAs($manager)->patch(route('devices.status', $device), ['status' => 'disposed', 'reason' => 'Scrapped'])->assertRedirect();
        $this->assertSame(DeviceStatus::Disposed, $device->fresh()->status);
    }

    public function test_it_officer_cannot_change_status(): void
    {
        [, $unit] = $this->orgWithTwoUnits();
        $device = Device::factory()->forUnit($unit)->create();

        $this->actingAs($this->makeUser('it-officer', [$unit]))
            ->patch(route('devices.status', $device), ['status' => 'damaged', 'reason' => 'x'])->assertForbidden();
    }
}
