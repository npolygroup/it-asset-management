<?php

namespace App\Reports\Definitions;

use App\Reports\PlacementSummaryReport;

class UnitAssetReport extends PlacementSummaryReport
{
    public function key(): string
    {
        return 'unit-assets';
    }

    public function title(): string
    {
        return 'Unit-wise asset report';
    }

    public function description(): string
    {
        return 'Device counts by status and purchase value for each unit.';
    }

    public function group(): string
    {
        return 'Summaries';
    }

    protected function groupBy(): string
    {
        return 'unit';
    }

    protected function groupLabel(): string
    {
        return 'Unit';
    }
}
