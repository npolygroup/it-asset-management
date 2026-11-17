<?php

namespace App\Reports\Definitions;

use App\Enums\MaintenanceStatus;
use App\Models\DeviceMaintenance;
use App\Reports\Report;
use App\Reports\ReportFilters;
use Illuminate\Database\Eloquent\Builder;

class UnderMaintenanceReport extends Report
{
    public function key(): string
    {
        return 'under-maintenance';
    }

    public function title(): string
    {
        return 'Under maintenance report';
    }

    public function description(): string
    {
        return 'Devices currently in repair: vendor, how long they have been away and cost so far.';
    }

    public function filters(): array
    {
        return ['date', 'organization', 'unit', 'category', 'search'];
    }

    public function dateLabel(): string
    {
        return 'Sent on';
    }

    public function columns(): array
    {
        return [
            'reference' => 'Reference', 'asset_code' => 'Asset ID', 'device' => 'Device', 'issue' => 'Problem',
            'vendor' => 'Vendor', 'sent' => 'Sent', 'expected' => 'Expected back', 'days_away' => 'Days away',
            'status' => 'Status', 'cost' => 'Cost so far', 'unit' => 'Unit',
        ];
    }

    public function numericColumns(): array
    {
        return ['days_away', 'cost'];
    }

    protected function query(ReportFilters $f): Builder
    {
        $q = DeviceMaintenance::query()
            ->with(['device', 'supplier', 'unit'])
            ->whereIn('device_maintenance.status', [MaintenanceStatus::Open, MaintenanceStatus::InProgress]);

        $f->applyDates($q, 'device_maintenance.sent_at');

        return $q
            ->when($f->organizationId, fn ($q, $id) => $q->where('device_maintenance.organization_id', $id))
            ->when($f->unitId, fn ($q, $id) => $q->where('device_maintenance.unit_id', $id))
            ->when($f->categoryId, fn ($q, $id) => $q->whereHas('device', fn ($d) => $d->where('device_category_id', $id)))
            ->when($f->search, fn ($q, $t) => $q->where(fn ($w) => $w->where('reference_no', 'like', "%{$t}%")
                ->orWhereHas('device', fn ($d) => $d->where('asset_code', 'like', "%{$t}%"))))
            ->orderBy('sent_at');
    }

    protected function map(mixed $m): array
    {
        $since = $m->sent_at ?? $m->created_at;

        return [
            'reference' => $m->reference_no,
            'asset_code' => $m->device->asset_code,
            'device' => $m->device->name,
            'issue' => $m->issue,
            'vendor' => $m->supplier?->name ?? 'In-house',
            'sent' => $m->sent_at?->format('d M Y'),
            'expected' => $m->expected_return_at?->format('d M Y'),
            'days_away' => (int) $since->copy()->startOfDay()->diffInDays(now()->startOfDay()),
            'status' => $m->status->label(),
            'cost' => $m->cost !== null ? (float) $m->cost : null,
            'unit' => $m->unit->name,
        ];
    }
}
