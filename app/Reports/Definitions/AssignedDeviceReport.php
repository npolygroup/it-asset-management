<?php

namespace App\Reports\Definitions;

use App\Enums\DeviceStatus;
use App\Reports\DeviceListReport;
use App\Reports\ReportFilters;
use Illuminate\Database\Eloquent\Builder;

class AssignedDeviceReport extends DeviceListReport
{
    public function key(): string
    {
        return 'assigned-devices';
    }

    public function title(): string
    {
        return 'Assigned device report';
    }

    public function description(): string
    {
        return 'Devices currently with employees, and since when.';
    }

    protected function statuses(): array
    {
        return [DeviceStatus::Assigned];
    }

    public function filters(): array
    {
        return array_merge(parent::filters(), ['employee']);
    }

    public function columns(): array
    {
        return [
            'asset_code' => 'Asset ID', 'name' => 'Device', 'category' => 'Category', 'serial' => 'Serial number',
            'holder' => 'Held by', 'holder_department' => 'Employee department', 'unit' => 'Unit',
            'since' => 'Assigned since', 'handover' => 'Handover ref.', 'condition' => 'Condition',
        ];
    }

    protected function query(ReportFilters $f): Builder
    {
        $f->applyEmployee($q = parent::query($f)->with(['activeAssignment.handover', 'currentEmployee.department']), 'currentEmployee');

        return $q;
    }

    protected function map(mixed $d): array
    {
        $base = parent::map($d);
        $a = $d->activeAssignment;

        return [
            'asset_code' => $base['asset_code'], 'name' => $base['name'], 'category' => $base['category'],
            'serial' => $base['serial'], 'holder' => $base['holder'],
            'holder_department' => $d->currentEmployee?->department?->name, 'unit' => $base['unit'],
            'since' => $a?->assigned_at->format('d M Y'), 'handover' => $a?->handover->reference_no,
            'condition' => $base['condition'],
        ];
    }
}
