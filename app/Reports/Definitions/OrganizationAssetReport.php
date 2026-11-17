<?php

namespace App\Reports\Definitions;

use App\Reports\PlacementSummaryReport;

class OrganizationAssetReport extends PlacementSummaryReport
{
    public function key(): string
    {
        return 'organization-assets';
    }

    public function title(): string
    {
        return 'Organization-wise asset report';
    }

    public function description(): string
    {
        return 'Device counts by status and purchase value for each organization.';
    }

    public function group(): string
    {
        return 'Summaries';
    }

    protected function groupBy(): string
    {
        return 'organization';
    }

    protected function groupLabel(): string
    {
        return 'Organization';
    }
}
