<?php

namespace Tests\Feature\Transaction;

use App\Enums\AssetEvent;
use App\Enums\AssignmentStatus;
use App\Enums\DeviceStatus;
use App\Enums\EmployeeStatus;
use App\Enums\TransactionStatus;
use App\Models\Device;
use App\Models\DeviceAccessory;
use App\Models\DeviceAssignment;
use App\Models\DeviceCategory;
use App\Models\Employee;
use App\Models\Handover;
use App\Models\ItemStock;
use App\Models\Organization;
use App\Models\Unit;
use App\Models\User;
use Tests\TestCase;

class HandoverTest extends TransactionTestCase
{
    public function test_completing_a_handover_assigns_devices_issues_stock_and_records_history(): void
    {
        $device = $this->device();
        $stock = $this->stock(10);
        $charger = DeviceAccessory::create(['name' => 'Charger', 'is_active' => true]);

        $this->actingAs($this->officer)->post(route('handovers.store'), $this->payload([
            ['type' => 'device', 'device_id' => $device->id, 'accessories' => [$charger->id => 1]],
            ['type' => 'stock', 'device_category_id' => $this->bag->id, 'quantity' => 2],
        ]))->assertRedirect();

        $handover = Handover::firstOrFail();
        $this->assertSame(TransactionStatus::Completed, $handover->status);
        $this->assertMatchesRegularExpression('/^HO-110-\d{4}-00001$/', $handover->reference_no);
        $this->assertSame('Rahim Hossain', $handover->employee_snapshot['name']);
        $this->assertSame($this->officer->id, $handover->handed_over_by);

        $device->refresh();
        $this->assertSame(DeviceStatus::Assigned, $device->status);
        $this->assertSame($this->employee->id, $device->current_employee_id);
        $this->assertSame(AssetEvent::HandedOver, $device->histories()->latest('id')->first()->event);

        $this->assertSame(2, DeviceAssignment::where('employee_id', $this->employee->id)->where('status', AssignmentStatus::Active)->count());
        $this->assertSame(1, DeviceAssignment::where('device_id', $device->id)->first()->accessories()->count());
        $this->assertSame(8, $stock->fresh()->quantity_on_hand);
    }

    public function test_draft_changes_nothing_until_completed(): void
    {
        $device = $this->device();

        $this->actingAs($this->officer)->post(route('handovers.store'), $this->payload([['type' => 'device', 'device_id' => $device->id]], 'draft'))
            ->assertRedirect();
        $handover = Handover::firstOrFail();
        $this->assertSame(TransactionStatus::Draft, $handover->status);
        $this->assertSame(DeviceStatus::Available, $device->fresh()->status);
        $this->assertSame(0, DeviceAssignment::count());

        $this->actingAs($this->officer)->post(route('handovers.complete', $handover))->assertRedirect();
        $this->assertSame(DeviceStatus::Assigned, $device->fresh()->status);

        // Completed handovers are read-only.
        $this->actingAs($this->officer)->get(route('handovers.edit', $handover))->assertForbidden();
        $this->actingAs($this->officer)->post(route('handovers.cancel', $handover))->assertForbidden();
    }

    public function test_unavailable_device_is_rejected_and_nothing_is_saved(): void
    {
        $device = $this->device(['status' => DeviceStatus::Damaged]);

        $this->actingAs($this->officer)->post(route('handovers.store'), $this->payload([['type' => 'device', 'device_id' => $device->id]]))
            ->assertSessionHasErrors('items');

        $this->assertSame(0, Handover::count()); // the draft was rolled back with the failed completion
        $this->assertSame(DeviceStatus::Damaged, $device->fresh()->status);
    }

    public function test_a_device_cannot_be_handed_over_twice(): void
    {
        $device = $this->device();
        $other = Employee::factory()->forUnit($this->unit)->create();

        $this->actingAs($this->officer)->post(route('handovers.store'), $this->payload([['type' => 'device', 'device_id' => $device->id]], 'draft'));
        $this->actingAs($this->officer)->post(route('handovers.store'), $this->payload([['type' => 'device', 'device_id' => $device->id]], 'draft', ['employee_id' => $other->id]));
        [$first, $second] = Handover::orderBy('id')->get();

        $this->actingAs($this->officer)->post(route('handovers.complete', $first))->assertRedirect();
        $this->actingAs($this->officer)->post(route('handovers.complete', $second))->assertSessionHasErrors('items');

        $this->assertSame(1, DeviceAssignment::where('device_id', $device->id)->count());
        $this->assertSame($this->employee->id, $device->fresh()->current_employee_id);
        $this->assertSame(TransactionStatus::Draft, $second->fresh()->status);
    }

    public function test_insufficient_stock_rolls_back_the_whole_handover(): void
    {
        $device = $this->device();
        $this->stock(1);

        $this->actingAs($this->officer)->post(route('handovers.store'), $this->payload([
            ['type' => 'device', 'device_id' => $device->id],
            ['type' => 'stock', 'device_category_id' => $this->bag->id, 'quantity' => 3],
        ]))->assertSessionHasErrors('items');

        $this->assertSame(DeviceStatus::Available, $device->fresh()->status);
        $this->assertSame(0, DeviceAssignment::count());
    }

    public function test_employee_or_device_outside_scope_is_rejected(): void
    {
        $foreignEmployee = Employee::factory()->forUnit($this->otherUnit)->create();
        $foreignDevice = Device::factory()->forUnit($this->otherUnit)->create(['device_category_id' => $this->laptop->id]);
        $device = $this->device();

        $this->actingAs($this->officer)->post(route('handovers.store'),
            $this->payload([['type' => 'device', 'device_id' => $device->id]], 'complete', ['employee_id' => $foreignEmployee->id]))
            ->assertSessionHasErrors('employee_id');

        $this->actingAs($this->officer)->post(route('handovers.store'), $this->payload([['type' => 'device', 'device_id' => $foreignDevice->id]]))
            ->assertSessionHasErrors('items.0.device_id');

        $this->assertSame(0, Handover::withoutGlobalScopes()->count());
    }

    public function test_resigned_employee_cannot_receive_devices(): void
    {
        $this->employee->forceFill(['status' => EmployeeStatus::Resigned])->save();

        $this->actingAs($this->officer)->post(route('handovers.store'), $this->payload([['type' => 'device', 'device_id' => $this->device()->id]]))
            ->assertSessionHasErrors('employee_id');
    }

    public function test_device_moves_to_the_employees_unit(): void
    {
        $manager = $this->makeUser('it-manager', [$this->unit, $this->otherUnit]);
        $device = Device::factory()->forUnit($this->otherUnit)->create(['device_category_id' => $this->laptop->id]);

        $this->actingAs($manager)->post(route('handovers.store'), $this->payload([['type' => 'device', 'device_id' => $device->id]]))->assertRedirect();

        $this->assertSame($this->unit->id, $device->fresh()->unit_id);
    }

    public function test_available_devices_endpoint_lists_only_available_devices_in_scope(): void
    {
        $this->device(['name' => 'Free Laptop', 'asset_code' => 'T-1']);
        $this->device(['name' => 'Busy Laptop', 'asset_code' => 'T-2', 'status' => DeviceStatus::Assigned]);
        Device::factory()->forUnit($this->otherUnit)->create(['name' => 'Foreign Laptop', 'asset_code' => 'T-3']);

        $json = $this->actingAs($this->officer)->getJson(route('handovers.available-devices', ['q' => 'Laptop']))->assertOk()->json();

        $this->assertSame(['Free Laptop'], array_column($json, 'name'));
    }

    public function test_pages_and_print_render(): void
    {
        $this->actingAs($this->officer)->post(route('handovers.store'), $this->payload([['type' => 'device', 'device_id' => $this->device()->id]]));
        $handover = Handover::firstOrFail();

        foreach ([route('handovers.index'), route('handovers.create'), route('handovers.show', $handover)] as $url) {
            $this->actingAs($this->officer)->get($url)->assertOk();
        }
        $this->actingAs($this->officer)->get(route('handovers.print', $handover))
            ->assertOk()->assertSee('IT Device Hand Over Form')->assertSee('Rahim Hossain')->assertSee($handover->reference_no)
            ->assertSee('images/npoly-logo-print.png'); // print forms always use the NPOLY group logo
    }

    public function test_handover_of_another_unit_returns_404(): void
    {
        $this->actingAs($this->officer)->post(route('handovers.store'), $this->payload([['type' => 'device', 'device_id' => $this->device()->id]]));
        $handover = Handover::firstOrFail();

        $stranger = $this->makeUser('it-officer', [$this->otherUnit]);
        $this->actingAs($stranger)->get(route('handovers.show', $handover))->assertNotFound();
        $this->actingAs($stranger)->get(route('handovers.print', $handover))->assertNotFound();
    }
}
