<?php

namespace App\Reports\Definitions;

use App\Enums\AssignmentStatus;
use App\Models\DeviceAssignment;
use App\Reports\Report;
use App\Reports\ReportFilters;
use Illuminate\Database\Eloquent\Builder;

class EmployeeAssetReport extends Report
{
    public function key(): string
    {
        return 'employee-assets';
    }

    public function title(): string
    {
        return 'Employee-wise asset report';
    }

    public function description(): string
    {
        return 'What each employee currently holds, including quantity items like bags and pen drives.';
    }

    public function group(): string
    {
        return 'Employees';
    }

    public function filters(): array
    {
        return ['date', 'organization', 'unit', 'department', 'category', 'employee'];
    }

    public function dateLabel(): string
    {
        return 'Assigned on';
    }

    public function columns(): array
    {
        return [
            'employee_code' => 'Employee ID', 'employee' => 'Employee', 'designation' => 'Designation', 'department' => 'Department',
            'unit' => 'Unit', 'item' => 'Item', 'asset_code' => 'Asset ID', 'serial' => 'Serial number', 'quantity' => 'Qty',
            'since' => 'Assigned since', 'handover' => 'Handover ref.',
        ];
    }

    public function numericColumns(): array
    {
        return ['quantity'];
    }

    protected function query(ReportFilters $f): Builder
    {
        $q = DeviceAssignment::query() // unit-scoped
            ->with(['employee.department', 'device', 'category', 'handover', 'unit'])
            ->where('device_assignments.status', AssignmentStatus::Active)
            ->join('employees', 'employees.id', '=', 'device_assignments.employee_id')
            ->select('device_assignments.*')
            ->orderBy('employees.name')->orderBy('device_assignments.assigned_at');

        $f->applyPlacement($q, 'device_assignments');
        $f->applyDates($q, 'device_assignments.assigned_at');
        $f->applyEmployee($q);

        return $q->when($f->categoryId, fn ($q, $id) => $q->where('device_assignments.device_category_id', $id));
    }

    protected function map(mixed $a): array
    {
        return [
            'employee_code' => $a->employee->employee_code,
            'employee' => $a->employee->name,
            'designation' => $a->employee->designation,
            'department' => $a->employee->department?->name,
            'unit' => $a->unit->name,
            'item' => $a->device?->name ?? $a->category->name,
            'asset_code' => $a->device?->asset_code,
            'serial' => $a->device?->serial_number,
            'quantity' => $a->quantity,
            'since' => $a->assigned_at->format('d M Y'),
            'handover' => $a->handover->reference_no,
        ];
    }

    public function summary(ReportFilters $f): array
    {
        $q = $this->query($f)->reorder();

        return [
            'Employees' => number_format((clone $q)->distinct()->count('device_assignments.employee_id')),
            'Items held' => number_format((int) (clone $q)->sum('device_assignments.quantity')),
        ];
    }
}
