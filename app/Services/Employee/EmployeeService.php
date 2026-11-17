<?php

namespace App\Services\Employee;

use App\Contracts\EmployeeDirectory;
use App\DTO\EmployeeData;
use App\Enums\EmployeeStatus;
use App\Exceptions\EmployeeDirectoryUnavailable;
use App\Models\Department;
use App\Models\Employee;
use App\Models\EmployeeTransfer;
use App\Models\Organization;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class EmployeeService
{
    public function __construct(private readonly EmployeeDirectory $directory) {}

    // =====================================================================
    // Lookup (used by handover / takeover / user forms)
    // =====================================================================

    /**
     * Resolve an employee code for the acting user.
     *
     * status:
     *  found       → employee is available locally (possibly just imported from the directory)
     *  prefill     → directory knows the employee but its unit could not be matched; form data provided
     *  not_found   → nobody knows this code → offer "Create New Employee"
     *  forbidden   → employee exists in a unit the user cannot access (no details are revealed)
     *  unavailable → directory is down; the user can still create the employee manually
     *
     * @return array{status: string, message?: string, source?: string, employee?: array, prefill?: array}
     */
    public function lookup(User $actor, string $code): array
    {
        $scope = $actor->accessScope();

        // Local DB first: bypass the global scope only to detect existence, then check access.
        $local = Employee::withoutGlobalScopes()->where('employee_code', $code)->first();

        if ($local !== null) {
            return $scope->allowsUnit($local->unit_id)
                ? ['status' => 'found', 'source' => 'local', 'employee' => $this->present($local)]
                : ['status' => 'forbidden', 'message' => "Employee {$code} is registered in a unit you cannot access."];
        }

        try {
            $data = $this->directoryLookup($code);
        } catch (EmployeeDirectoryUnavailable) {
            return ['status' => 'unavailable', 'message' => 'The employee directory is not responding. You can enter the employee manually.'];
        }

        if ($data === null) {
            return ['status' => 'not_found', 'message' => "Employee {$code} was not found."];
        }

        $mapped = $this->mapToLocal($data);

        if ($mapped['unit_id'] === null) {
            return [
                'status' => 'prefill',
                'message' => 'Found in the HR directory, but the unit could not be matched. Check the details and save.',
                'prefill' => $this->prefill($data, $mapped),
            ];
        }

        if (! $scope->allowsUnit($mapped['unit_id'])) {
            return ['status' => 'forbidden', 'message' => "Employee {$code} belongs to a unit you cannot access."];
        }

        if (! $actor->can('employee.create')) {
            return ['status' => 'not_found', 'message' => "Employee {$code} is not registered yet. Ask an IT officer to add them."];
        }

        return ['status' => 'found', 'source' => 'directory', 'employee' => $this->present($this->import($actor, $data, $mapped))];
    }

    /** Directory results are cached; misses are not, so a newly added employee shows up immediately. */
    private function directoryLookup(string $code): ?EmployeeData
    {
        $cached = Cache::remember(
            'employee-directory:'.sha1($code),
            now()->addMinutes(config('itams.employee_api.cache_minutes')),
            fn () => $this->directory->findByCode($code)?->toArray(),
        );

        return $cached === null ? null : new EmployeeData(...$cached);
    }

    /** @return array{organization_id: ?int, unit_id: ?int, department_id: ?int} */
    private function mapToLocal(EmployeeData $data): array
    {
        $org = $data->organizationCode ? Organization::active()->where('code', $data->organizationCode)->first() : null;

        $unit = $org && $data->unitCode
            ? Unit::active()->where('organization_id', $org->id)->where('code', $data->unitCode)->first()
            : null;

        $department = $org
            ? Department::withoutGlobalScopes()->where('organization_id', $org->id)
                ->where(fn ($q) => $q->where('code', $data->departmentCode ?? '')->orWhere('name', $data->departmentName ?? ''))
                ->first()
            : null;

        return ['organization_id' => $org?->id, 'unit_id' => $unit?->id, 'department_id' => $department?->id];
    }

    private function import(User $actor, EmployeeData $data, array $mapped): Employee
    {
        $employee = new Employee($this->prefill($data, $mapped));
        $employee->organization_id = $mapped['organization_id'];
        $employee->unit_id = $mapped['unit_id'];
        $employee->forceFill(['status' => EmployeeStatus::Active, 'source' => 'api', 'api_synced_at' => now()]);

        try {
            $employee->save();
        } catch (UniqueConstraintViolationException) {
            // Imported concurrently by another request: use that record.
            return Employee::withoutGlobalScopes()->where('employee_code', $data->employeeCode)->firstOrFail();
        }

        activity('employee')->causedBy($actor)->performedOn($employee)->event('employee_imported')
            ->log("Imported employee {$employee->employee_code} from the HR directory");

        return $employee;
    }

    private function prefill(EmployeeData $data, array $mapped): array
    {
        return array_filter([
            'employee_code' => $data->employeeCode,
            'name' => $data->name,
            'designation' => $data->designation,
            'organization_id' => $mapped['organization_id'],
            'unit_id' => $mapped['unit_id'],
            'department_id' => $mapped['department_id'],
            'email' => $data->email,
            'mobile' => $data->mobile,
            'pabx' => $data->pabx,
            'floor' => $data->floor,
            'joining_date' => $data->joiningDate && strtotime($data->joiningDate) ? $data->joiningDate : null,
        ], fn ($v) => $v !== null);
    }

    /** Safe JSON representation for lookups (only fields printed on the handover form). */
    public function present(Employee $employee): array
    {
        $employee->loadMissing(['organization', 'unit', 'department']);

        return [
            'id' => $employee->id,
            'employee_code' => $employee->employee_code,
            'name' => $employee->name,
            'designation' => $employee->designation,
            'organization' => $employee->organization?->name,
            'unit_id' => $employee->unit_id,
            'unit' => $employee->unit?->name,
            'department' => $employee->department?->name,
            'email' => $employee->email,
            'mobile' => $employee->mobile,
            'pabx' => $employee->pabx,
            'floor' => $employee->floor,
            'ip_address' => $employee->ip_address,
            'joining_date' => $employee->joining_date?->toDateString(),
            'end_date' => $employee->end_date?->toDateString(),
            'status' => $employee->status->value,
            'status_label' => $employee->status->label(),
        ];
    }

    // =====================================================================
    // Writes
    // =====================================================================

    public function create(User $actor, array $data): Employee
    {
        $unit = $this->assertUnit($actor, (int) $data['unit_id']);
        $this->assertUnitInOrganization($unit, (int) $data['organization_id']);
        $this->assertDepartment($unit, $data['department_id'] ?? null);

        return DB::transaction(function () use ($actor, $data, $unit) {
            $employee = new Employee($data);
            $employee->organization_id = $unit->organization_id;
            $employee->forceFill(['status' => EmployeeStatus::Active, 'source' => 'manual'])->save();

            activity('employee')->causedBy($actor)->performedOn($employee)->event('employee_created')
                ->log("Created employee {$employee->employee_code}");

            return $employee;
        });
    }

    /**
     * Edits details, Employee ID, organization and unit. A unit change needs the transfer
     * permission and is recorded as an EmployeeTransfer so the history stays complete.
     */
    public function update(User $actor, Employee $employee, array $data): Employee
    {
        $unitChanged = (int) $data['unit_id'] !== (int) $employee->unit_id;
        // The current unit stays valid even if it was deactivated since.
        $unit = $unitChanged ? $this->assertUnit($actor, (int) $data['unit_id']) : $employee->unit;
        $this->assertUnitInOrganization($unit, (int) $data['organization_id']);
        $this->assertDepartment($unit, $data['department_id'] ?? null);

        if ($unitChanged) {
            if (! $actor->can('transfer', $employee)) {
                throw ValidationException::withMessages(['unit_id' => 'You are not allowed to move employees to another unit.']);
            }
            if ($employee->activeAssignments()->exists()) {
                throw ValidationException::withMessages([
                    'unit_id' => 'This employee still holds devices from the current unit. Record a takeover first.',
                ]);
            }
        }

        unset($data['unit_id'], $data['organization_id']);

        return DB::transaction(function () use ($actor, $employee, $data, $unit, $unitChanged) {
            $from = ['organization_id' => $employee->organization_id, 'unit_id' => $employee->unit_id, 'department_id' => $employee->department_id];
            $oldCode = $employee->employee_code;

            $employee->fill($data);
            $employee->organization_id = $unit->organization_id;
            $employee->unit_id = $unit->id;
            $changed = array_keys($employee->getDirty());
            $employee->save();

            if ($unitChanged) {
                EmployeeTransfer::create([
                    'employee_id' => $employee->id,
                    'from_organization_id' => $from['organization_id'],
                    'from_unit_id' => $from['unit_id'],
                    'from_department_id' => $from['department_id'],
                    'to_organization_id' => $unit->organization_id,
                    'to_unit_id' => $unit->id,
                    'to_department_id' => $employee->department_id,
                    'effective_date' => now()->toDateString(),
                    'reason' => 'Changed from the employee edit form',
                    'created_by' => $actor->id,
                ]);
            }

            activity('employee')->causedBy($actor)->performedOn($employee)->event('employee_updated')
                ->withProperties(array_filter([
                    'changed_fields' => $changed,
                    'old_employee_code' => $oldCode !== $employee->employee_code ? $oldCode : null,
                    'from_unit_id' => $unitChanged ? $from['unit_id'] : null,
                    'to_unit_id' => $unitChanged ? $unit->id : null,
                ]))
                ->log("Updated employee {$employee->employee_code}");

            return $employee;
        });
    }

    public function transfer(User $actor, Employee $employee, array $data): EmployeeTransfer
    {
        $toUnit = $this->assertUnit($actor, (int) $data['to_unit_id'], 'to_unit_id');
        $this->assertDepartment($toUnit, $data['to_department_id'] ?? null, 'to_department_id');

        if ($toUnit->id === $employee->unit_id && (int) ($data['to_department_id'] ?? 0) === (int) $employee->department_id) {
            throw ValidationException::withMessages(['to_unit_id' => 'Choose a different unit or department.']);
        }

        if ($toUnit->id !== $employee->unit_id && $employee->activeAssignments()->exists()) {
            throw ValidationException::withMessages([
                'to_unit_id' => 'This employee still holds devices from the current unit. Record a takeover first.',
            ]);
        }

        return DB::transaction(function () use ($actor, $employee, $data, $toUnit) {
            $transfer = EmployeeTransfer::create([
                'employee_id' => $employee->id,
                'from_organization_id' => $employee->organization_id,
                'from_unit_id' => $employee->unit_id,
                'from_department_id' => $employee->department_id,
                'to_organization_id' => $toUnit->organization_id,
                'to_unit_id' => $toUnit->id,
                'to_department_id' => $data['to_department_id'] ?? null,
                'effective_date' => $data['effective_date'],
                'reason' => $data['reason'] ?? null,
                'created_by' => $actor->id,
            ]);

            $employee->organization_id = $toUnit->organization_id;
            $employee->unit_id = $toUnit->id;
            $employee->department_id = $data['to_department_id'] ?? null;
            $employee->save();

            activity('employee')->causedBy($actor)->performedOn($employee)->event('employee_transferred')
                ->withProperties(['from_unit_id' => $transfer->from_unit_id, 'to_unit_id' => $toUnit->id])
                ->log("Transferred employee {$employee->employee_code} to {$toUnit->name}");

            return $transfer;
        });
    }

    /** Resignation, termination, leave or reactivation. Outstanding devices are reported, not blocked. */
    public function changeStatus(User $actor, Employee $employee, EmployeeStatus $status, ?string $endDate, ?string $remarks): int
    {
        $employee->forceFill([
            'status' => $status,
            'end_date' => in_array($status, [EmployeeStatus::Resigned, EmployeeStatus::Terminated], true) ? $endDate : null,
        ])->save();

        activity('employee')->causedBy($actor)->performedOn($employee)->event('employee_status_changed')
            ->withProperties(['status' => $status->value, 'end_date' => $endDate, 'remarks' => $remarks])
            ->log("Employee {$employee->employee_code} marked {$status->label()}");

        return $employee->activeAssignments()->count();
    }

    // ---------------------------------------------------------------------

    private function assertUnit(User $actor, int $unitId, string $field = 'unit_id'): Unit
    {
        $unit = Unit::visibleTo($actor)->active()->find($unitId);

        if ($unit === null) {
            throw ValidationException::withMessages([$field => 'The selected unit is invalid.']);
        }

        return $unit;
    }

    private function assertUnitInOrganization(Unit $unit, int $organizationId): void
    {
        if ((int) $unit->organization_id !== $organizationId) {
            throw ValidationException::withMessages(['unit_id' => 'The selected unit does not belong to the selected organization.']);
        }
    }

    private function assertDepartment(Unit $unit, mixed $departmentId, string $field = 'department_id'): void
    {
        if ($departmentId === null || $departmentId === '') {
            return;
        }

        $valid = Department::withoutGlobalScopes()->whereKey($departmentId)
            ->where('organization_id', $unit->organization_id)->exists();

        if (! $valid) {
            throw ValidationException::withMessages([$field => 'The department does not belong to the selected unit\'s organization.']);
        }
    }
}
