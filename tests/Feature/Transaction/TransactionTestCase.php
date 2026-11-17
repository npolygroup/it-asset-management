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

/** Shared fixture: one organization (code 110), two units, an employee and an IT officer. */
abstract class TransactionTestCase extends TestCase
{
    protected Unit $unit;

    protected Unit $otherUnit;

    protected Employee $employee;

    protected User $officer;

    protected DeviceCategory $laptop;

    protected DeviceCategory $bag;

    protected function setUp(): void
    {
        parent::setUp();
        $org = Organization::factory()->create(['code' => '110']);
        $this->unit = Unit::factory()->for($org)->create();
        $this->otherUnit = Unit::factory()->for($org)->create();
        $this->employee = Employee::factory()->forUnit($this->unit)->create(['name' => 'Rahim Hossain']);
        $this->officer = $this->makeUser('it-officer', [$this->unit]);
        $this->laptop = DeviceCategory::factory()->create(['code' => 'LAP', 'name' => 'Laptop', 'is_serialized' => true]);
        $this->bag = DeviceCategory::factory()->create(['code' => 'LBG', 'name' => 'Laptop Bag', 'is_serialized' => false]);
    }

    protected function device(array $attrs = []): Device
    {
        return Device::factory()->forUnit($this->unit)->create(array_merge(['device_category_id' => $this->laptop->id], $attrs));
    }

    protected function stock(int $qty): ItemStock
    {
        $this->actingAs($this->officer)->post(route('stock.receive'), [
            'unit_id' => $this->unit->id, 'device_category_id' => $this->bag->id, 'quantity' => $qty,
        ]);

        return ItemStock::withoutGlobalScopes()->where('device_category_id', $this->bag->id)->firstOrFail();
    }

    protected function payload(array $items, string $action = 'complete', array $overrides = []): array
    {
        return array_merge([
            'employee_id' => $this->employee->id,
            'handover_date' => now()->toDateString(),
            'action' => $action,
            'items' => $items,
        ], $overrides);
    }

}
