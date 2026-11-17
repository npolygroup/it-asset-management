<?php

namespace App\Services\Transaction;

use App\Enums\AssetEvent;
use App\Enums\AssignmentStatus;
use App\Enums\DeviceStatus;
use App\Enums\EmployeeStatus;
use App\Enums\StockMovementType;
use App\Enums\TransactionStatus;
use App\Models\Device;
use App\Models\DeviceAccessory;
use App\Models\DeviceAssignment;
use App\Models\DeviceAssignmentAccessory;
use App\Models\DeviceCategory;
use App\Models\Employee;
use App\Models\Handover;
use App\Models\ItemStock;
use App\Models\User;
use App\Services\Asset\AssetHistoryRecorder;
use App\Services\Asset\StockService;
use App\Services\Employee\EmployeeService;
use App\Services\Support\ReferenceNumberGenerator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Device handover (IT → employee).
 *
 *   saveDraft()  — create or edit a draft (no device changes yet)
 *   complete()   — in ONE transaction with row locks: re-check every device is
 *                  Available, create assignments, mark devices Assigned, issue
 *                  stock, record history (Business Rules 1, 2, 5, 6, 12, 14)
 *   cancel()     — drafts only
 */
class HandoverService
{
    public function __construct(
        private readonly ReferenceNumberGenerator $numbers,
        private readonly AssetHistoryRecorder $history,
        private readonly StockService $stock,
        private readonly EmployeeService $employees,
    ) {}

    /**
     * @param  array{employee_id:int, handover_date:string, remarks?:?string, items:list<array>}  $data
     */
    public function saveDraft(User $actor, array $data, ?Handover $handover = null): Handover
    {
        if ($handover !== null && $handover->status !== TransactionStatus::Draft) {
            throw ValidationException::withMessages(['handover' => 'Only draft handovers can be edited.']);
        }

        $employee = $this->resolveEmployee($data['employee_id']);
        $lines = $this->resolveLines($data['items']);

        return DB::transaction(function () use ($actor, $data, $handover, $employee, $lines) {
            $handover ??= new Handover;
            $creating = ! $handover->exists;

            $handover->fill(['handover_date' => $data['handover_date'], 'remarks' => $data['remarks'] ?? null]);
            $handover->forceFill([
                // Ownership always follows the employee, never the request.
                'organization_id' => $employee->organization_id,
                'unit_id' => $employee->unit_id,
                'department_id' => $employee->department_id,
                'employee_id' => $employee->id,
                'employee_snapshot' => $this->snapshot($employee),
                'handed_over_by' => $actor->id,
                'status' => TransactionStatus::Draft,
            ]);

            if ($creating) {
                $handover->reference_no = $this->numbers->yearly(
                    $employee->organization_id, $employee->organization->code, 'handover', 'HO');
            }
            $handover->save();

            // Draft lines are replaced wholesale; nothing references them until completion.
            $handover->items()->delete();
            foreach ($lines as $i => $line) {
                $handover->items()->create(array_merge($line, ['line_no' => $i + 1]));
            }

            activity('handover')->causedBy($actor)->performedOn($handover)
                ->event($creating ? 'handover_drafted' : 'handover_draft_updated')
                ->log(($creating ? 'Drafted' : 'Updated draft').' handover '.$handover->reference_no);

            return $handover;
        });
    }

    public function complete(User $actor, Handover $handover): Handover
    {
        return DB::transaction(function () use ($actor, $handover) {
            $locked = Handover::whereKey($handover->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== TransactionStatus::Draft) {
                throw ValidationException::withMessages(['handover' => 'This handover is already '.strtolower($locked->status->label()).'.']);
            }

            $employee = Employee::with(['unit', 'department'])->findOrFail($locked->employee_id);
            if (in_array($employee->status, [EmployeeStatus::Resigned, EmployeeStatus::Terminated], true)) {
                throw ValidationException::withMessages(['employee_id' => "{$employee->name} is {$employee->status->label()}; devices cannot be handed over."]);
            }

            $items = $locked->items()->with('category')->get();
            if ($items->isEmpty()) {
                throw ValidationException::withMessages(['items' => 'Add at least one item before completing the handover.']);
            }

            // Lock every device in a stable order (prevents deadlocks between concurrent handovers).
            $deviceIds = $items->pluck('device_id')->filter()->sort()->values();
            $devices = Device::whereIn('id', $deviceIds)->orderBy('id')->lockForUpdate()->get()->keyBy('id');

            $errors = [];
            foreach ($deviceIds as $id) {
                $device = $devices->get($id);
                if ($device === null) {
                    $errors[] = 'A selected device is no longer accessible.';
                } elseif (! $device->status->isAssignable()) {
                    $errors[] = "{$device->asset_code} is {$device->status->label()} and cannot be handed over.";
                }
            }
            if ($errors) {
                throw ValidationException::withMessages(['items' => $errors]);
            }

            $date = $locked->handover_date->toDateString();

            foreach ($items as $item) {
                $assignment = (new DeviceAssignment)->forceFill([
                    'device_id' => $item->device_id,
                    'device_category_id' => $item->device_category_id,
                    'employee_id' => $employee->id,
                    'organization_id' => $locked->organization_id,
                    'unit_id' => $locked->unit_id,
                    'department_id' => $locked->department_id,
                    'handover_id' => $locked->id,
                    'handover_item_id' => $item->id,
                    'quantity' => $item->quantity,
                    'assigned_at' => $date,
                    'status' => AssignmentStatus::Active,
                ]);
                // The unique active_device_id index is the database backstop for Business Rule 1.
                $assignment->save();

                if ($item->device_id) {
                    $this->assignDevice($actor, $locked, $item, $devices[$item->device_id], $employee, $assignment);
                } else {
                    $this->issueStock($actor, $locked, $item);
                }
            }

            $locked->forceFill(['status' => TransactionStatus::Completed, 'completed_at' => now()])->save();

            activity('handover')->causedBy($actor)->performedOn($locked)->event('handover_completed')
                ->withProperties(['employee' => $employee->employee_code, 'items' => $items->count()])
                ->log("Completed handover {$locked->reference_no} to {$employee->name}");

            return $locked;
        });
    }

    public function cancel(User $actor, Handover $handover): Handover
    {
        if ($handover->status !== TransactionStatus::Draft) {
            throw ValidationException::withMessages(['handover' => 'Only drafts can be cancelled.']);
        }

        $handover->forceFill(['status' => TransactionStatus::Cancelled, 'cancelled_by' => $actor->id, 'cancelled_at' => now()])->save();

        activity('handover')->causedBy($actor)->performedOn($handover)->event('handover_cancelled')
            ->log("Cancelled draft handover {$handover->reference_no}");

        return $handover;
    }

    // ---------------------------------------------------------------------

    private function assignDevice(User $actor, Handover $handover, $item, Device $device, Employee $employee, DeviceAssignment $assignment): void
    {
        $fromUnitId = $device->unit_id;

        // The device moves with its holder, so the holder's unit can see and take it back.
        $device->forceFill([
            'status' => DeviceStatus::Assigned,
            'current_employee_id' => $employee->id,
            'organization_id' => $handover->organization_id,
            'unit_id' => $handover->unit_id,
            'department_id' => $handover->department_id,
        ])->save();

        // Snapshot what was printed on the form.
        $item->forceFill([
            'model_name' => $item->model_name ?: $device->model,
            'serial_number' => $device->serial_number,
            'condition' => $item->condition ?: $device->condition->value,
            'description' => $item->description ?: $this->describe($device),
        ])->save();

        foreach ((array) $item->accessories as $accessoryId => $qty) {
            (new DeviceAssignmentAccessory(['device_accessory_id' => $accessoryId, 'quantity' => $qty]))
                ->forceFill(['device_assignment_id' => $assignment->id])->save();
        }

        $this->history->record($device, AssetEvent::HandedOver, "Handed over to {$employee->name} ({$employee->employee_code})",
            $actor, DeviceStatus::Available, DeviceStatus::Assigned, $handover, $employee->id,
            $fromUnitId !== $handover->unit_id ? ['moved_from_unit_id' => $fromUnitId] : []);
    }

    private function issueStock(User $actor, Handover $handover, $item): void
    {
        $stock = ItemStock::where('unit_id', $handover->unit_id)->where('device_category_id', $item->device_category_id)->first();

        if ($stock === null) {
            throw ValidationException::withMessages(['items' => "No {$item->category->name} in stock for this unit."]);
        }

        try {
            $this->stock->move($actor, $stock, StockMovementType::Issue, $item->quantity, 'Handover '.$handover->reference_no, $handover);
        } catch (ValidationException) {
            throw ValidationException::withMessages([
                'items' => "Not enough {$item->category->name} in stock (needed {$item->quantity}, have {$stock->fresh()->quantity_on_hand}).",
            ]);
        }
    }

    private function resolveEmployee(mixed $employeeId): Employee
    {
        $employee = Employee::with('organization')->find($employeeId); // scoped: other units → null

        if ($employee === null) {
            throw ValidationException::withMessages(['employee_id' => 'Select a valid employee.']);
        }

        return $employee;
    }

    /** Validate and normalise submitted lines. @return list<array> */
    private function resolveLines(array $items): array
    {
        $lines = [];
        $seenDevices = [];
        $seenCategories = [];
        $accessoryIds = DeviceAccessory::where('is_active', true)->pluck('id')->all();

        foreach (array_values($items) as $i => $item) {
            $n = $i + 1;

            if ($item['type'] === 'device') {
                $device = Device::with('category')->find($item['device_id']); // scoped
                if ($device === null) {
                    throw ValidationException::withMessages(["items.{$i}.device_id" => "Line {$n}: device not found."]);
                }
                if (isset($seenDevices[$device->id])) {
                    throw ValidationException::withMessages(['items' => "{$device->asset_code} is listed twice."]);
                }
                $seenDevices[$device->id] = true;

                $accessories = [];
                foreach ((array) ($item['accessories'] ?? []) as $accId => $qty) {
                    if ((int) $qty > 0 && in_array((int) $accId, $accessoryIds, true)) {
                        $accessories[(int) $accId] = (int) $qty;
                    }
                }

                $lines[] = [
                    'device_category_id' => $device->device_category_id,
                    'device_id' => $device->id,
                    'description' => $item['description'] ?? null,
                    'model_name' => $device->model,
                    'serial_number' => $device->serial_number,
                    'quantity' => 1,
                    'condition' => $item['condition'] ?? null,
                    'accessories' => $accessories ?: null,
                    'remarks' => $item['remarks'] ?? null,
                ];
            } else {
                $category = DeviceCategory::active()->where('is_serialized', false)->find($item['device_category_id']);
                if ($category === null) {
                    throw ValidationException::withMessages(["items.{$i}.device_category_id" => "Line {$n}: choose a stock item."]);
                }
                if (isset($seenCategories[$category->id])) {
                    throw ValidationException::withMessages(['items' => "{$category->name} is listed twice; combine the quantities."]);
                }
                $seenCategories[$category->id] = true;

                $lines[] = [
                    'device_category_id' => $category->id,
                    'device_id' => null,
                    'description' => $item['description'] ?? null,
                    'model_name' => $item['model_name'] ?? null,
                    'quantity' => (int) $item['quantity'],
                    'remarks' => $item['remarks'] ?? null,
                ];
            }
        }

        return $lines;
    }

    private function snapshot(Employee $employee): array
    {
        return array_intersect_key($this->employees->present($employee), array_flip([
            'employee_code', 'name', 'designation', 'organization', 'unit', 'department', 'email', 'mobile',
            'pabx', 'floor', 'ip_address', 'joining_date', 'end_date',
        ]));
    }

    private function describe(Device $device): string
    {
        $specs = array_filter([$device->processor, $device->ram, $device->storage]);

        return trim($device->name.($specs ? ' ('.implode(', ', $specs).')' : '').' '.$device->asset_code);
    }
}
