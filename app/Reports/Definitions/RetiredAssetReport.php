<?php

namespace App\Reports\Definitions;

use App\Enums\DeviceStatus;
use App\Reports\DeviceListReport;

class RetiredAssetReport extends DeviceListReport
{
    public function key(): string
    {
        return 'retired-assets';
    }

    public function title(): string
    {
        return 'Retired and disposed asset report';
    }

    public function description(): string
    {
        return 'Devices taken out of service.';
    }

    protected function statuses(): array
    {
        return [DeviceStatus::Retired, DeviceStatus::Disposed];
    }
}
