<?php

namespace App\Reports;

use App\Enums\DeviceStatus;
use App\Models\Device;
use Illuminate\Database\Eloquent\Builder;

/** Base for every "list of devices" report; subclasses fix the status set and columns. */
abstract class DeviceListReport extends Report
{
    /** @return list<DeviceStatus> empty = all statuses (user may filter) */
    protected function statuses(): array
    {
        return [];
    }

    public function filters(): array
    {
        $filters = ['date', 'organization', 'unit', 'department', 'category', 'search'];

        return count($this->statuses()) === 1 ? $filters : array_merge($filters, ['status']);
    }

    public function dateLabel(): string
    {
        return 'Purchase date';
    }

    public function statusOptions(): array
    {
        $cases = $this->statuses() ?: DeviceStatus::cases();

        return collect($cases)->mapWithKeys(fn (DeviceStatus $s) => [$s->value => $s->label()])->all();
    }

    public function columns(): array
    {
        return [
            'asset_code' => 'Asset ID', 'name' => 'Device', 'category' => 'Category', 'serial' => 'Serial number',
            'model' => 'Brand / model', 'unit' => 'Unit', 'department' => 'Department', 'status' => 'Status',
            'condition' => 'Condition', 'holder' => 'Held by', 'purchase_date' => 'Purchased', 'price' => 'Price',
            'warranty_end' => 'Warranty ends',
        ];
    }

    public function numericColumns(): array
    {
        return ['price'];
    }

    protected function dateColumn(): string
    {
        return 'devices.purchase_date';
    }

    protected function query(ReportFilters $f): Builder
    {
        $q = Device::query()->with(['category', 'brand', 'unit', 'department', 'currentEmployee']);

        $f->applyPlacement($q, 'devices');
        $f->applyDates($q, $this->dateColumn());

        if ($this->statuses()) {
            $q->whereIn('devices.status', $this->statuses());
        }

        return $q
            ->when($f->status && isset($this->statusOptions()[$f->status]), fn ($q) => $q->where('devices.status', $f->status))
            ->when($f->categoryId, fn ($q, $id) => $q->where('device_category_id', $id))
            ->when($f->search, fn ($q, $t) => $q->where(fn ($w) => $w->where('asset_code', 'like', "%{$t}%")
                ->orWhere('serial_number', 'like', "%{$t}%")->orWhere('name', 'like', "%{$t}%")->orWhere('model', 'like', "%{$t}%")))
            ->orderBy('asset_code');
    }

    protected function map(mixed $d): array
    {
        return [
            'asset_code' => $d->asset_code,
            'name' => $d->name,
            'category' => $d->category->name,
            'serial' => $d->serial_number,
            'model' => trim(($d->brand?->name ?? '').' '.($d->model ?? '')),
            'unit' => $d->unit->name,
            'department' => $d->department?->name,
            'status' => $d->status->label(),
            'condition' => $d->condition->label(),
            'holder' => $d->currentEmployee ? $d->currentEmployee->name.' ('.$d->currentEmployee->employee_code.')' : null,
            'purchase_date' => $d->purchase_date?->format('d M Y'),
            'price' => $d->purchase_price !== null ? (float) $d->purchase_price : null,
            'warranty_end' => $d->warranty_end?->format('d M Y'),
        ];
    }

    public function summary(ReportFilters $f): array
    {
        $base = $this->query($f)->reorder();
        $value = (float) (clone $base)->sum('purchase_price');

        return [
            'Devices' => number_format((clone $base)->count()),
            'Purchase value' => number_format($value, 2),
        ];
    }
}
