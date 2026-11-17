<?php

namespace App\Reports;

use App\Enums\DeviceStatus;
use App\Models\Device;
use Illuminate\Database\Eloquent\Builder;

/** Device counts per status, grouped by organization / unit / department. */
abstract class PlacementSummaryReport extends Report
{
    /** organization | unit | department */
    abstract protected function groupBy(): string;

    abstract protected function groupLabel(): string;

    public function filters(): array
    {
        return ['organization', 'unit', 'department', 'category'];
    }

    public function columns(): array
    {
        $cols = ['group' => $this->groupLabel(), 'total' => 'Total'];
        foreach (DeviceStatus::cases() as $s) {
            $cols[$s->value] = $s->label();
        }

        return $cols + ['value' => 'Purchase value'];
    }

    public function numericColumns(): array
    {
        return array_merge(['total', 'value'], DeviceStatus::values());
    }

    protected function query(ReportFilters $f): Builder
    {
        $key = $this->groupBy().'_id';
        $table = $this->groupBy() === 'department' ? 'departments' : $this->groupBy().'s';

        $selects = ["devices.{$key} as group_id", 'COUNT(*) as total', 'COALESCE(SUM(devices.purchase_price), 0) as value'];
        foreach (DeviceStatus::values() as $status) {
            $selects[] = "SUM(CASE WHEN devices.status = '{$status}' THEN 1 ELSE 0 END) as `{$status}`";
        }

        $q = Device::query()
            ->selectRaw(implode(', ', $selects))
            ->addSelect(["{$table}.name as group_name"])
            ->leftJoin($table, "{$table}.id", '=', "devices.{$key}")
            ->groupBy("devices.{$key}", "{$table}.name")
            ->orderBy("{$table}.name");

        $f->applyPlacement($q, 'devices');

        return $q->when($f->categoryId, fn ($q, $id) => $q->where('devices.device_category_id', $id));
    }

    protected function map(mixed $row): array
    {
        $out = ['group' => $row->group_name ?? 'Not set', 'total' => (int) $row->total];
        foreach (DeviceStatus::values() as $status) {
            $out[$status] = (int) $row->{$status};
        }

        return $out + ['value' => (float) $row->value];
    }

    public function total(ReportFilters $f): int
    {
        return $this->query($f)->get()->count();
    }

    public function paginate(ReportFilters $f, int $perPage = 25): \Illuminate\Contracts\Pagination\LengthAwarePaginator
    {
        // Grouped queries can't use the default count; groups are few, so paginate in memory.
        $rows = $this->query($f)->get()->map(fn ($r) => $this->map($r));
        $page = \Illuminate\Pagination\Paginator::resolveCurrentPage();

        return (new \Illuminate\Pagination\LengthAwarePaginator($rows->forPage($page, $perPage)->values(), $rows->count(), $perPage, $page,
            ['path' => request()->url()]))->withQueryString();
    }

    public function rows(ReportFilters $f, ?int $limit = null): \Generator
    {
        foreach ($this->query($f)->get() as $i => $row) {
            if ($limit !== null && $i >= $limit) {
                return;
            }
            yield $this->map($row);
        }
    }
}
