<?php

namespace App\Reports\Definitions;

use App\Enums\DeviceStatus;
use App\Reports\DeviceListReport;

class DamagedAssetReport extends DeviceListReport
{
    public function key(): string
    {
        return 'damaged-assets';
    }

    public function title(): string
    {
        return 'Damaged asset report';
    }

    public function description(): string
    {
        return 'Devices marked damaged and not in repair.';
    }

    protected function statuses(): array
    {
        return [DeviceStatus::Damaged];
    }
}
