<?php

namespace App\Reports;

use App\Reports\Definitions;
use Illuminate\Support\Collection;

/** The 16 reports, in the order they appear on the Reports page. */
class ReportRegistry
{
    private const REPORTS = [
        Definitions\TotalAssetReport::class,
        Definitions\AvailableDeviceReport::class,
        Definitions\AssignedDeviceReport::class,
        Definitions\EmployeeAssetReport::class,
        Definitions\OrganizationAssetReport::class,
        Definitions\UnitAssetReport::class,
        Definitions\DepartmentAssetReport::class,
        Definitions\HandoverReport::class,
        Definitions\TakeoverReport::class,
        Definitions\AssetHistoryReport::class,
        Definitions\WarrantyExpiryReport::class,
        Definitions\UnderMaintenanceReport::class,
        Definitions\DamagedAssetReport::class,
        Definitions\LostAssetReport::class,
        Definitions\RetiredAssetReport::class,
        Definitions\ResignationClearanceReport::class,
    ];

    /** @return Collection<string, Report> keyed by report key */
    public function all(): Collection
    {
        return collect(self::REPORTS)->map(fn ($class) => app($class))->keyBy(fn (Report $r) => $r->key());
    }

    public function find(string $key): ?Report
    {
        return $this->all()->get($key);
    }
}
