<?php

namespace App\Reports\Definitions;

use App\Enums\DeviceStatus;
use App\Reports\DeviceListReport;

class AvailableDeviceReport extends DeviceListReport
{
    public function key(): string
    {
        return 'available-devices';
    }

    public function title(): string
    {
        return 'Available device report';
    }

    public function description(): string
    {
        return 'Devices in store and ready to hand over.';
    }

    protected function statuses(): array
    {
        return [DeviceStatus::Available];
    }
}
