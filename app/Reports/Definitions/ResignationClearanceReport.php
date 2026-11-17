<?php

namespace App\Reports\Definitions;

use App\Enums\EmployeeStatus;
use App\Models\Employee;
use App\Reports\Report;
use App\Reports\ReportFilters;
use Illuminate\Database\Eloquent\Builder;

/**
 * Leavers (resigned / terminated / transferred out) and whether they have
 * returned everything. Status filter: pending = still holding items.
 */
class ResignationClearanceReport extends Report
{
    public function key(): string
    {
        return 'resignation-clearance';
    }

    public function title(): string
    {
        return 'Employee resignation asset clearance report';
    }

    public function description(): string
    {
        return 'Employees who have left, and whether all their IT equipment has been returned.';
    }

    public function group(): string
    {
        return 'Employees';
    }

    public function filters(): array
    {
        return ['date', 'organization', 'unit', 'department', 'employee', 'status'];
    }

    public function dateLabel(): string
    {
        return 'Last working day';
    }

    public function statusOptions(): array
    {
        return ['pending' => 'Clearance pending', 'cleared' => 'Cleared'];
    }

    public function columns(): array
    {
        return [
            'employee_code' => 'Employee ID', 'employee' => 'Employee', 'designation' => 'Designation',
            'department' => 'Department', 'unit' => 'Unit', 'status' => 'Status', 'end_date' => 'Last working day',
            'outstanding' => 'Items still held', 'items' => 'Outstanding items', 'clearance' => 'Clearance',
        ];
    }

    public function numericColumns(): array
    {
        return ['outstanding'];
    }

    protected function query(ReportFilters $f): Builder
    {
        $q = Employee::query()
            ->whereIn('employees.status', [EmployeeStatus::Resigned, EmployeeStatus::Terminated, EmployeeStatus::Transferred])
            ->with(['department', 'unit', 'activeAssignments.device', 'activeAssignments.category'])
            ->withCount('activeAssignments');

        $f->applyPlacement($q, 'employees');
        $f->applyDates($q, 'employees.end_date');
        $f->applyEmployee($q, null);

        return $q
            ->when($f->status === 'pending', fn ($q) => $q->has('activeAssignments'))
            ->when($f->status === 'cleared', fn ($q) => $q->doesntHave('activeAssignments'))
            ->orderByDesc('end_date')->orderBy('name');
    }

    protected function map(mixed $e): array
    {
        return [
            'employee_code' => $e->employee_code,
            'employee' => $e->name,
            'designation' => $e->designation,
            'department' => $e->department?->name,
            'unit' => $e->unit->name,
            'status' => $e->status->label(),
            'end_date' => $e->end_date?->format('d M Y'),
            'outstanding' => $e->active_assignments_count,
            'items' => $e->activeAssignments->map(fn ($a) => $a->device?->asset_code ?? $a->category->name.' x'.$a->quantity)->implode(', ') ?: null,
            'clearance' => $e->active_assignments_count ? 'Pending' : 'Cleared',
        ];
    }

    public function summary(ReportFilters $f): array
    {
        $q = $this->query($f)->reorder();

        return [
            'Leavers' => number_format((clone $q)->count()),
            'Clearance pending' => number_format((clone $q)->has('activeAssignments')->count()),
        ];
    }
}
