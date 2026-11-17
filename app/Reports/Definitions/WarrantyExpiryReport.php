<?php

namespace App\Reports\Definitions;

use App\Reports\DeviceListReport;
use App\Reports\ReportFilters;
use Illuminate\Database\Eloquent\Builder;

/** Without dates: warranties ending in the next 90 days. With dates: warranties ending in that range. */
class WarrantyExpiryReport extends DeviceListReport
{
    public function key(): string
    {
        return 'warranty-expiry';
    }

    public function title(): string
    {
        return 'Warranty expiry report';
    }

    public function description(): string
    {
        return 'Devices whose warranty ends in the chosen period (next 90 days by default).';
    }

    public function dateLabel(): string
    {
        return 'Warranty ends';
    }

    protected function dateColumn(): string
    {
        return 'devices.warranty_end';
    }

    public function columns(): array
    {
        return [
            'asset_code' => 'Asset ID', 'name' => 'Device', 'category' => 'Category', 'serial' => 'Serial number',
            'unit' => 'Unit', 'status' => 'Status', 'holder' => 'Held by', 'warranty_end' => 'Warranty ends', 'days_left' => 'Days left',
        ];
    }

    public function numericColumns(): array
    {
        return ['days_left'];
    }

    protected function query(ReportFilters $f): Builder
    {
        $q = parent::query($f)->whereNotNull('devices.warranty_end')->reorder('devices.warranty_end');

        if (! $f->from && ! $f->to) {
            $q->whereBetween('devices.warranty_end', [now()->toDateString(), now()->addDays(90)->toDateString()]);
        }

        return $q;
    }

    protected function map(mixed $d): array
    {
        $base = parent::map($d);

        return array_intersect_key($base, $this->columns()) + [
            'days_left' => (int) now()->startOfDay()->diffInDays($d->warranty_end, false),
        ];
    }
}
