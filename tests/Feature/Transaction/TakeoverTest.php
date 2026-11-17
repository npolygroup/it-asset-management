<?php

namespace Tests\Feature\Transaction;

use App\Enums\AssetEvent;
use App\Enums\AssignmentStatus;
use App\Enums\DeviceStatus;
use App\Models\Device;
use App\Models\DeviceAccessory;
use App\Models\DeviceAssignment;
use App\Models\DeviceMaintenance;
use App\Models\Employee;
use App\Models\Takeover;

class TakeoverTest extends TransactionTestCase
{
    private Device $laptopDevice;

    private DeviceAccessory $charger;

    /** Hand over one laptop (with charger) and 3 bags, then return the assignments keyed by device/stock. */
    private function handOver(): array
    {
        $this->laptopDevice = $this->device();
        $this->stock(5);
        $this->charger = DeviceAccessory::create(['name' => 'Charger', 'is_active' => true]);

        $this->actingAs($this->officer)->post(route('handovers.store'), $this->payload([
            ['type' => 'device', 'device_id' => $this->laptopDevice->id, 'accessories' => [$this->charger->id => 1]],
            ['type' => 'stock', 'device_category_id' => $this->bag->id, 'quantity' => 3],
        ]))->assertRedirect();

        return [
            DeviceAssignment::where('device_id', $this->laptopDevice->id)->with('accessories')->firstOrFail(),
            DeviceAssignment::whereNull('device_id')->firstOrFail(),
        ];
    }

    private function takeover(array $items, array $overrides = [])
    {
        return $this->actingAs($this->officer)->post(route('takeovers.store'), array_merge([
            'employee_id' => $this->employee->id,
            'takeover_date' => now()->toDateString(),
            'reason' => 'resignation',
            'items' => $items,
        ], $overrides));
    }

    public function test_good_return_makes_device_available_and_records_missing_accessory(): void
    {
        [$laptop, $bags] = $this->handOver();
        $accId = $laptop->accessories->first()->id;

        $this->takeover([
            $laptop->id => ['return_condition' => 'good', 'accessories' => [$accId => 0]],
            $bags->id => ['return_condition' => 'good', 'quantity_returned' => 2],
        ])->assertRedirect();

        $takeover = Takeover::firstOrFail();
        $this->assertMatchesRegularExpression('/^TO-110-\d{4}-00001$/', $takeover->reference_no);

        $device = $this->laptopDevice->fresh();
        $this->assertSame(DeviceStatus::Available, $device->status);
        $this->assertNull($device->current_employee_id);
        $this->assertSame(AssetEvent::TakenOver, $device->histories()->latest('id')->first()->event);

        $laptop->refresh();
        $this->assertSame(AssignmentStatus::Returned, $laptop->status);
        $this->assertNotNull($laptop->returned_at);
        $this->assertSame(1, $laptop->accessories()->first()->missing_quantity);

        // 5 received − 3 issued + 2 returned
        $this->assertSame(4, \App\Models\ItemStock::withoutGlobalScopes()->first()->quantity_on_hand);
        $this->assertSame(0, $this->employee->activeAssignments()->count());
    }

    public function test_damaged_return_can_open_maintenance_or_mark_damaged(): void
    {
        [$laptop] = $this->handOver();

        $this->takeover([$laptop->id => ['return_condition' => 'damaged', 'damage_details' => 'Cracked screen', 'needs_repair' => '1']])
            ->assertRedirect();

        $this->assertSame(DeviceStatus::UnderMaintenance, $this->laptopDevice->fresh()->status);
        $maintenance = DeviceMaintenance::firstOrFail();
        $this->assertSame('Cracked screen', $maintenance->issue);
        $this->assertNotNull($maintenance->takeover_item_id);
        $this->assertSame(DeviceStatus::Available, $maintenance->status_before);
    }

    public function test_damage_details_are_required_and_not_returned_means_lost(): void
    {
        [$laptop] = $this->handOver();

        $this->takeover([$laptop->id => ['return_condition' => 'damaged']])->assertSessionHasErrors('items.'.$laptop->id.'.damage_details');

        $this->takeover([$laptop->id => ['return_condition' => 'not_returned']])->assertRedirect();
        $this->assertSame(DeviceStatus::Lost, $this->laptopDevice->fresh()->status);
        $this->assertSame(AssignmentStatus::Lost, $laptop->fresh()->status);
    }

    public function test_an_assignment_cannot_be_taken_over_twice(): void
    {
        [$laptop] = $this->handOver();

        $this->takeover([$laptop->id => ['return_condition' => 'good']])->assertRedirect();
        $this->takeover([$laptop->id => ['return_condition' => 'good']])->assertSessionHasErrors('items');

        $this->assertSame(1, Takeover::count());
    }

    public function test_items_of_another_employee_are_rejected(): void
    {
        [$laptop] = $this->handOver();
        $other = Employee::factory()->forUnit($this->unit)->create();

        $this->takeover([$laptop->id => ['return_condition' => 'good']], ['employee_id' => $other->id])
            ->assertSessionHasErrors('items');
        $this->assertSame(DeviceStatus::Assigned, $this->laptopDevice->fresh()->status);
    }

    public function test_previous_assignment_history_is_kept_after_reassignment(): void
    {
        [$laptop] = $this->handOver();
        $this->takeover([$laptop->id => ['return_condition' => 'good']]);

        $next = Employee::factory()->forUnit($this->unit)->create();
        $this->actingAs($this->officer)->post(route('handovers.store'),
            $this->payload([['type' => 'device', 'device_id' => $this->laptopDevice->id]], 'complete', ['employee_id' => $next->id]))
            ->assertRedirect();

        $history = DeviceAssignment::where('device_id', $this->laptopDevice->id)->orderBy('id')->get();
        $this->assertCount(2, $history);
        $this->assertSame([$this->employee->id, $next->id], $history->pluck('employee_id')->all());
        $this->assertNotNull($history[0]->returned_at);
        $this->assertNull($history[1]->returned_at);
    }

    public function test_holdings_endpoint_is_scoped(): void
    {
        $this->handOver();

        $this->actingAs($this->officer)->getJson(route('takeovers.holdings', $this->employee))
            ->assertOk()->assertJsonCount(2);

        $this->actingAs($this->makeUser('it-officer', [$this->otherUnit]))
            ->getJson(route('takeovers.holdings', $this->employee))->assertNotFound();
    }

    public function test_takeover_pages_render(): void
    {
        [$laptop] = $this->handOver();
        $this->takeover([$laptop->id => ['return_condition' => 'fair']]);
        $takeover = Takeover::firstOrFail();

        foreach ([route('takeovers.index'), route('takeovers.create'), route('takeovers.create', ['employee' => $this->employee->id]),
            route('takeovers.show', $takeover), route('history.index'), route('employees.show', $this->employee)] as $url) {
            $this->actingAs($this->officer)->get($url)->assertOk();
        }
        $this->actingAs($this->officer)->get(route('takeovers.print', $takeover))->assertOk()->assertSee('IT Device Take Over Form');
    }
}
