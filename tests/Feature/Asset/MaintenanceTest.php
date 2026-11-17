<?php

namespace Tests\Feature\Asset;

use App\Enums\DeviceStatus;
use App\Enums\MaintenanceStatus;
use App\Models\Device;
use App\Models\DeviceMaintenance;
use App\Models\Organization;
use App\Models\Unit;
use Tests\TestCase;

class MaintenanceTest extends TestCase
{
    private Unit $unit;

    protected function setUp(): void
    {
        parent::setUp();
        $this->unit = Unit::factory()->for(Organization::factory()->create(['code' => '110']))->create();
    }

    private function open(Device $device)
    {
        return $this->actingAs($this->makeUser('it-officer', [$this->unit]))
            ->post(route('maintenance.store'), ['device_id' => $device->id, 'issue' => 'Battery dead']);
    }

    public function test_opening_maintenance_marks_device_under_maintenance(): void
    {
        $device = Device::factory()->forUnit($this->unit)->create();

        $this->open($device)->assertRedirect();

        $record = DeviceMaintenance::firstOrFail();
        $this->assertMatchesRegularExpression('/^MT-110-\d{4}-00001$/', $record->reference_no);
        $this->assertSame(DeviceStatus::UnderMaintenance, $device->fresh()->status);
        $this->assertSame(DeviceStatus::Available, $record->status_before);
    }

    public function test_assigned_device_cannot_be_sent_directly(): void
    {
        $device = Device::factory()->forUnit($this->unit)->create(['status' => DeviceStatus::Assigned]);

        $this->open($device)->assertSessionHasErrors('device_id');
        $this->assertSame(0, DeviceMaintenance::count());
    }

    public function test_repaired_returns_device_to_available_and_cannot_close_twice(): void
    {
        $device = Device::factory()->forUnit($this->unit)->create(['status' => DeviceStatus::Damaged]);
        $this->open($device);
        $record = DeviceMaintenance::firstOrFail();
        $officer = $this->makeUser('it-officer', [$this->unit]);
        $close = ['outcome' => 'repaired', 'resolution' => 'Battery replaced', 'cost' => '3500.50', 'completed_at' => now()->toDateString()];

        $this->actingAs($officer)->post(route('maintenance.close', $record), $close)->assertRedirect();
        $this->assertSame(DeviceStatus::Available, $device->fresh()->status);
        $this->assertSame(MaintenanceStatus::Completed, $record->fresh()->status);
        $this->assertSame('3500.50', $record->fresh()->cost);

        $this->actingAs($officer)->post(route('maintenance.close', $record), $close)->assertForbidden();
    }

    public function test_unrepairable_marks_device_damaged_and_cancel_restores_previous_status(): void
    {
        $officer = $this->makeUser('it-officer', [$this->unit]);

        $a = Device::factory()->forUnit($this->unit)->create();
        $this->open($a);
        $this->actingAs($officer)->post(route('maintenance.close', DeviceMaintenance::where('device_id', $a->id)->first()),
            ['outcome' => 'unrepairable', 'resolution' => 'Board dead', 'completed_at' => now()->toDateString()]);
        $this->assertSame(DeviceStatus::Damaged, $a->fresh()->status);

        $b = Device::factory()->forUnit($this->unit)->create(['status' => DeviceStatus::Damaged]);
        $this->open($b);
        $this->actingAs($officer)->post(route('maintenance.cancel', DeviceMaintenance::where('device_id', $b->id)->first()), ['reason' => 'Mistake']);
        $this->assertSame(DeviceStatus::Damaged, $b->fresh()->status);
    }

    public function test_device_of_another_unit_cannot_be_sent_and_records_are_scoped(): void
    {
        $other = Unit::factory()->create();
        $foreign = Device::factory()->forUnit($other)->create();

        $this->open($foreign)->assertSessionHasErrors('device_id');

        $this->actingAs($this->makeUser('it-officer', [$other]))->post(route('maintenance.store'), ['device_id' => $foreign->id, 'issue' => 'x']);
        $record = DeviceMaintenance::withoutGlobalScopes()->firstOrFail();
        $this->actingAs($this->makeUser('it-officer', [$this->unit]))->get(route('maintenance.show', $record))->assertNotFound();
    }

    public function test_pages_render(): void
    {
        $device = Device::factory()->forUnit($this->unit)->create();
        $this->open($device);
        $officer = $this->makeUser('it-officer', [$this->unit]);

        foreach ([route('maintenance.index'), route('maintenance.index', ['status' => 'closed']), route('maintenance.create'),
            route('maintenance.create', ['device' => $device->id]), route('maintenance.show', DeviceMaintenance::first())] as $url) {
            $this->actingAs($officer)->get($url)->assertOk();
        }
    }
}
