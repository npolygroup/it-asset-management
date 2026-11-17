<?php

namespace App\Reports\Definitions;

use App\Enums\DeviceStatus;
use App\Reports\DeviceListReport;

class TotalAssetReport extends DeviceListReport
{
    public function key(): string
    {
        return 'total-assets';
    }

    public function title(): string
    {
        return 'Total asset report';
    }

    public function description(): string
    {
        return 'Every registered device with its placement, status, holder and purchase details.';
    }

    protected function statuses(): array
    {
        return [];
    }
}
