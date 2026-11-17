<?php

namespace App\Reports\Definitions;

use App\Enums\DeviceStatus;
use App\Reports\DeviceListReport;
use App\Reports\ReportFilters;
use Illuminate\Database\Eloquent\Builder;

class LostAssetReport extends DeviceListReport
{
    public function key(): string
    {
        return 'lost-assets';
    }

    public function title(): string
    {
        return 'Lost asset report';
    }

    public function description(): string
    {
        return 'Devices marked lost, with the last person who held them.';
    }

    protected function statuses(): array
    {
        return [DeviceStatus::Lost];
    }

    public function columns(): array
    {
        return [
            'asset_code' => 'Asset ID', 'name' => 'Device', 'category' => 'Category', 'serial' => 'Serial number',
            'unit' => 'Unit', 'last_holder' => 'Last holder', 'returned' => 'Assignment closed', 'price' => 'Price',
        ];
    }

    protected function query(ReportFilters $f): Builder
    {
        return parent::query($f)->with('latestAssignment.employee');
    }

    protected function map(mixed $d): array
    {
        $base = parent::map($d);
        $last = $d->latestAssignment;

        return [
            'asset_code' => $base['asset_code'], 'name' => $base['name'], 'category' => $base['category'], 'serial' => $base['serial'],
            'unit' => $base['unit'],
            'last_holder' => $last ? $last->employee->name.' ('.$last->employee->employee_code.')' : null,
            'returned' => $last?->returned_at?->format('d M Y'),
            'price' => $base['price'],
        ];
    }
}
