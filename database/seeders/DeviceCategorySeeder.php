<?php

namespace Database\Seeders;

use App\Models\DeviceAccessory;
use App\Models\DeviceCategory;
use Illuminate\Database\Seeder;

class DeviceCategorySeeder extends Seeder
{
    public function run(): void
    {
        // [code, name, serialized, has specs] — order follows the paper handover form first.
        $categories = [
            ['PC', 'Full Set PC', true, true],
            ['LAP', 'Laptop', true, true],
            ['LBG', 'Laptop Bag', false, false],
            ['KBD', 'Keyboard', false, false],
            ['MOU', 'Mouse', false, false],
            ['PEN', 'Pen Drive', false, false],
            ['MDM', 'Modem', true, false],
            ['EXH', 'Ex-HDD / Ex-ROM', true, false],
            ['DSK', 'Desktop', true, true],
            ['MON', 'Monitor', true, false],
            ['PRN', 'Printer', true, false],
            ['SCN', 'Scanner', true, false],
            ['MOB', 'Mobile Phone', true, false],
            ['TAB', 'Tablet', true, true],
            ['RTR', 'Router', true, false],
            ['SWT', 'Switch', true, false],
            ['UPS', 'UPS', true, false],
            ['PRJ', 'Projector', true, false],
            ['OTH', 'Other IT Equipment', true, false],
        ];

        foreach ($categories as $i => [$code, $name, $serialized, $specs]) {
            DeviceCategory::updateOrCreate(['code' => $code], [
                'name' => $name,
                'is_serialized' => $serialized,
                'has_specs' => $specs,
                'sort_order' => ($i + 1) * 10,
                'is_active' => true,
            ]);
        }

        foreach (['Charger / Power Adapter', 'Power Cable', 'HDMI Cable', 'VGA Cable', 'Network Cable', 'SIM Card'] as $name) {
            DeviceAccessory::firstOrCreate(['name' => $name], ['is_active' => true]);
        }
    }
}
