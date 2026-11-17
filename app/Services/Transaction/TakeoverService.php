<?php

namespace App\Services\Transaction;

use App\Enums\AssetEvent;
use App\Enums\AssignmentStatus;
use App\Enums\DeviceCondition;
use App\Enums\DeviceStatus;
use App\Enums\ReturnCondition;
use App\Enums\StockMovementType;
use App\Enums\TakeoverReason;
use App\Enums\TransactionStatus;
use App\Models\Device;
use App\Models\DeviceAssignment;
use App\Models\Employee;
use App\Models\ItemStock;
use App\Models\Takeover;
use App\Models\TakeoverItem;
use App\Models\User;
use App\Services\Asset\AssetHistoryRecorder;
use App\Services\Asset\MaintenanceService;
use App\Services\Asset\StockService;
use App\Services\Employee\EmployeeService;
use App\Services\Support\ReferenceNumberGenerator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Device takeover (employee → IT). Completed in one locked transaction:
 *  - every selected assignment must be active and belong to the employee (Rule 3)
 *  - each assignment can be closed exactly once (Rule 15; unique takeover_item_id backs this up)
 *  - device status follows the return condition (Rule 5):
 *      good / fair            → Available
 *      poor / damaged         → Under Maintenance (if repair requested) or Damaged
 *      not returned           → Lost
 *  - previous assignment rows are closed, never deleted (Rule 4)
 */
class TakeoverService
{
    public function __construct(
        private readonly ReferenceNumberGenerator $numbers,
        private readonly AssetHistoryRecorder $history,
        private readonly StockService $stock,
        private readonly MaintenanceService $maintenance,
        private readonly EmployeeService $employees,
    ) {}

    /**
     * @param  array{employee_id:int, takeover_date:string, reason:string, remarks?:?string,
     *               items: array<int, array{return_condition:string, quantity_returned?:int, damage_details?:?string,
     *               needs_repair?:bool, remarks?:?string, accessories?:array<int,int>}>}  $data  items keyed by assignment id
     */
    public function complete(User $actor, array $data): Takeover
    {
        $employee = Employee::with('organization')->find($data['employee_id']); // scoped
        if ($employee === null) {
            throw ValidationException::withMessages(['employee_id' => 'Select a valid employee.']);
        }
        if (empty($data['items'])) {
            throw ValidationException::withMessages(['items' => 'Select at least one item to take over.']);
        }

        return DB::transaction(function () use ($actor, $data, $employee) {
            $assignmentIds = collect(array_keys($data['items']))->map(fn ($id) => (int) $id)->sort()->values();

            $assignments = DeviceAssignment::whereIn('id', $assignmentIds)
                ->with(['category', 'accessories.accessory', 'handover'])
                ->orderBy('id')->lockForUpdate()->get()->keyBy('id');

            foreach ($assignmentIds as $id) {
                $a = $assignments->get($id);
                if ($a === null || $a->employee_id !== $employee->id) {
                    throw ValidationException::withMessages(['items' => 'One of the selected items is not held by this employee.']);
                }
                if ($a->status !== AssignmentStatus::Active || $a->returned_at !== null) {
                    throw ValidationException::withMessages(['items' => 'One of the selected items has already been taken over.']);
                }
            }

            $takeover = new Takeover([
                'takeover_date' => $data['takeover_date'],
                'reason' => $data['reason'],
                'remarks' => $data['remarks'] ?? null,
            ]);
            $takeover->forceFill([
                'reference_no' => $this->numbers->yearly($employee->organization_id, $employee->organization->code, 'takeover', 'TO'),
                'organization_id' => $employee->organization_id,
                'unit_id' => $employee->unit_id,
                'department_id' => $employee->department_id,
                'employee_id' => $employee->id,
                'employee_snapshot' => array_intersect_key($this->employees->present($employee), array_flip([
                    'employee_code', 'name', 'designation', 'organization', 'unit', 'department', 'email', 'mobile',
                    'pabx', 'floor', 'ip_address', 'joining_date', 'end_date',
                ])),
                'taken_over_by' => $actor->id,
                'status' => TransactionStatus::Completed,
                'completed_at' => now(),
            ])->save();

            foreach ($assignmentIds as $id) {
                $this->closeAssignment($actor, $takeover, $assignments[$id], $data['items'][$id], $employee);
            }

            activity('takeover')->causedBy($actor)->performedOn($takeover)->event('takeover_completed')
                ->withProperties(['employee' => $employee->employee_code, 'items' => $assignmentIds->count()])
                ->log("Completed takeover {$takeover->reference_no} from {$employee->name}");

            return $takeover;
        });
    }

    private function closeAssignment(User $actor, Takeover $takeover, DeviceAssignment $assignment, array $input, Employee $employee): void
    {
        $condition = ReturnCondition::from($input['return_condition']);
        $isDevice = $assignment->device_id !== null;
        $returnedQty = $isDevice
            ? ($condition === ReturnCondition::NotReturned ? 0 : 1)
            : min((int) ($input['quantity_returned'] ?? 0), $assignment->quantity);
        $needsRepair = $isDevice && ! empty($input['needs_repair'])
            && in_array($condition, [ReturnCondition::Poor, ReturnCondition::Damaged], true);

        $resulting = match (true) {
            ! $isDevice => null,
            $condition === ReturnCondition::NotReturned => DeviceStatus::Lost,
            $needsRepair => DeviceStatus::UnderMaintenance,
            in_array($condition, [ReturnCondition::Poor, ReturnCondition::Damaged], true) => DeviceStatus::Damaged,
            default => DeviceStatus::Available,
        };

        $item = new TakeoverItem([
            'device_assignment_id' => $assignment->id,
            'quantity_returned' => $returnedQty,
            'return_condition' => $condition,
            'damage_details' => $input['damage_details'] ?? null,
            'needs_repair' => $needsRepair,
            'resulting_status' => $resulting,
            'remarks' => $input['remarks'] ?? null,
        ]);
        $item->forceFill(['takeover_id' => $takeover->id, 'device_id' => $assignment->device_id])->save();

        $assignment->forceFill([
            'returned_at' => $takeover->takeover_date->toDateString(),
            'takeover_item_id' => $item->id,
            'status' => $returnedQty === 0 ? AssignmentStatus::Lost : AssignmentStatus::Returned,
        ])->save();

        // Accessories: record returned and missing counts.
        foreach ($assignment->accessories as $acc) {
            $returned = min(max(0, (int) ($input['accessories'][$acc->id] ?? 0)), $acc->quantity);
            $acc->forceFill(['returned_quantity' => $returned, 'missing_quantity' => $acc->quantity - $returned])->save();
        }

        $isDevice
            ? $this->returnDevice($actor, $takeover, $assignment, $item, $condition, $resulting, $employee)
            : $this->returnStock($actor, $takeover, $assignment, $condition, $returnedQty);
    }

    private function returnDevice(User $actor, Takeover $takeover, DeviceAssignment $assignment, TakeoverItem $item,
        ReturnCondition $condition, DeviceStatus $resulting, Employee $employee): void
    {
        $device = Device::whereKey($assignment->device_id)->lockForUpdate()->firstOrFail();

        $deviceCondition = match ($condition) {
            ReturnCondition::Good => DeviceCondition::Good,
            ReturnCondition::Fair => DeviceCondition::Fair,
            ReturnCondition::Poor => DeviceCondition::Poor,
            default => DeviceCondition::Damaged,
        };

        // First return it to IT as Available/Damaged/Lost; repair (if any) is opened afterwards.
        $afterReturn = $resulting === DeviceStatus::UnderMaintenance ? DeviceStatus::Available : $resulting;
        $device->forceFill([
            'status' => $afterReturn,
            'current_employee_id' => null,
            'condition' => $condition === ReturnCondition::NotReturned ? $device->condition : $deviceCondition,
        ])->save();

        $this->history->record($device, $condition === ReturnCondition::NotReturned ? AssetEvent::Lost : AssetEvent::TakenOver,
            ($condition === ReturnCondition::NotReturned ? 'Not returned by ' : 'Returned by ')
                ."{$employee->name} ({$employee->employee_code}), condition {$condition->label()}",
            $actor, DeviceStatus::Assigned, $afterReturn, $takeover, $employee->id,
            array_filter(['damage' => $item->damage_details]));

        if ($resulting === DeviceStatus::UnderMaintenance) {
            $this->maintenance->open($actor, $device, [
                'issue' => $item->damage_details ?: "Returned in {$condition->label()} condition (takeover {$takeover->reference_no})",
                'sent_at' => $takeover->takeover_date->toDateString(),
            ], $item);
        }
    }

    /** Returned quantity items in usable condition go back into the unit's stock. */
    private function returnStock(User $actor, Takeover $takeover, DeviceAssignment $assignment, ReturnCondition $condition, int $qty): void
    {
        if ($qty < 1 || ! in_array($condition, [ReturnCondition::Good, ReturnCondition::Fair], true)) {
            return;
        }

        $stock = ItemStock::withoutGlobalScopes()->firstOrCreate(
            ['unit_id' => $assignment->unit_id, 'device_category_id' => $assignment->device_category_id],
            ['organization_id' => $assignment->organization_id],
        );

        $this->stock->move($actor, $stock, StockMovementType::Return, $qty, 'Takeover '.$takeover->reference_no, $takeover);
    }

    /** Current holdings of an employee for the takeover form. */
    public function holdings(Employee $employee): array
    {
        return $employee->activeAssignments()
            ->with(['device', 'category', 'handover', 'accessories.accessory'])
            ->orderBy('assigned_at')->orderBy('id')
            ->get()
            ->map(fn (DeviceAssignment $a) => [
                'id' => $a->id,
                'is_device' => $a->device_id !== null,
                'category' => $a->category->name,
                'asset_code' => $a->device?->asset_code,
                'name' => $a->device?->name ?? $a->category->name,
                'serial_number' => $a->device?->serial_number,
                'quantity' => $a->quantity,
                'assigned_at' => $a->assigned_at->format('d M Y'),
                'handover_ref' => $a->handover->reference_no,
                'accessories' => $a->accessories->map(fn ($acc) => [
                    'id' => $acc->id, 'name' => $acc->accessory->name, 'quantity' => $acc->quantity,
                ])->values(),
            ])->all();
    }

    public static function reasons(): array
    {
        return TakeoverReason::options();
    }
}
