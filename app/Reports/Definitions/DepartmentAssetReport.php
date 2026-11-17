<?php

namespace App\Reports\Definitions;

use App\Reports\PlacementSummaryReport;

class DepartmentAssetReport extends PlacementSummaryReport
{
    public function key(): string
    {
        return 'department-assets';
    }

    public function title(): string
    {
        return 'Department-wise asset report';
    }

    public function description(): string
    {
        return 'Device counts by status and purchase value for each department.';
    }

    public function group(): string
    {
        return 'Summaries';
    }

    protected function groupBy(): string
    {
        return 'department';
    }

    protected function groupLabel(): string
    {
        return 'Department';
    }
}
