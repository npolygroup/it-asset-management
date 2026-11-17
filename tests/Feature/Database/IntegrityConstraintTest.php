<?php

namespace Tests\Feature\Database;

use App\Enums\AssetEvent;
use App\Models\AssetHistory;
use App\Models\Device;
use App\Models\DeviceAssignment;
use App\Models\HandoverItem;
use Illuminate\Database\QueryException;
use LogicException;
use Tests\TestCase;

/**
 * Business rules enforced by the database itself, independent of application code.
 */
class IntegrityConstraintTest extends TestCase
{
    private function assign(HandoverItem $item, ?string $returnedAt = null): DeviceAssignment
    {
        $handover = $item->handover;

        return (new DeviceAssignment)->forceFill([
            'device_id' => $item->device_id,
            'device_category_id' => $item->device_category_id,
            'employee_id' => $handover->employee_id,
            'organization_id' => $handover->organization_id,
            'unit_id' => $handover->unit_id,
            'handover_id' => $handover->id,
            'handover_item_id' => $item->id,
            'assigned_at' => now()->toDateString(),
            'returned_at' => $returnedAt,
            'status' => $returnedAt ? 'returned' : 'active',
        ]);
    }

    public function test_a_device_cannot_have_two_active_assignments(): void
    {
        $device = Device::factory()->create();
        $this->assign(HandoverItem::factory()->create(['device_id' => $device->id]))->save();

        $this->expectException(QueryException::class);
        $this->assign(HandoverItem::factory()->create(['device_id' => $device->id]))->save();
    }

    public function test_a_returned_device_can_be_assigned_again(): void
    {
        $device = Device::factory()->create();
        $first = $this->assign(HandoverItem::factory()->create(['device_id' => $device->id]));
        $first->save();
        $first->forceFill(['returned_at' => now()->toDateString(), 'status' => 'returned'])->save();

        $this->assign(HandoverItem::factory()->create(['device_id' => $device->id]))->save();

        $this->assertSame(2, DeviceAssignment::where('device_id', $device->id)->count());
        $this->assertSame(1, DeviceAssignment::where('device_id', $device->id)->whereNull('returned_at')->count());
    }

    public function test_serial_numbers_are_unique(): void
    {
        Device::factory()->create(['serial_number' => 'SN-DUP-1']);

        $this->expectException(QueryException::class);
        Device::factory()->create(['serial_number' => 'SN-DUP-1']);
    }

    public function test_asset_history_is_append_only(): void
    {
        $device = Device::factory()->create();
        $history = (new AssetHistory)->forceFill([
            'device_id' => $device->id, 'event' => AssetEvent::Registered,
            'organization_id' => $device->organization_id, 'unit_id' => $device->unit_id,
            'description' => 'Registered',
        ]);
        $history->save();

        $this->expectException(LogicException::class);
        $history->delete();
    }
}
