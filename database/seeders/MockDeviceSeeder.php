<?php

namespace Database\Seeders;

use App\Enums\DeviceStatus;
use App\Models\Brand;
use App\Models\DeviceCategory;
use App\Models\Supplier;
use App\Models\Unit;
use App\Models\User;
use App\Services\Asset\DeviceService;
use App\Services\Asset\StockService;
use Illuminate\Database\Seeder;

/**
 * OPTIONAL MOCK DATA — additive only, never deletes anything.
 *   php artisan db:seed --class=MockDeviceSeeder
 *
 * Registers sample devices in every active unit through DeviceService (so asset IDs,
 * history and audit logs are real) and receives sample stock of quantity items.
 */
class MockDeviceSeeder extends Seeder
{
    public function run(DeviceService $devices, StockService $stock): void
    {
        if (app()->isProduction()) {
            $this->command?->error('MockDeviceSeeder refused to run in production.');

            return;
        }

        $actor = User::role(config('itams.super_admin_role'))->firstOrFail();
        $supplier = Supplier::where('is_active', true)->value('id');
        $cat = fn (string $code) => DeviceCategory::where('code', $code)->first();

        $models = [
            ['LAP', 'Dell Latitude 5440', 'Dell', 'Latitude 5440', 'Intel Core i5-1345U', '16 GB', '512 GB SSD', 'Windows 11 Pro', 95000],
            ['LAP', 'HP ProBook 450 G10', 'HP', 'ProBook 450 G10', 'Intel Core i5-1335U', '8 GB', '512 GB SSD', 'Windows 11 Pro', 82000],
            ['PC', 'Lenovo ThinkCentre M70s', 'Lenovo', 'M70s Gen 4', 'Intel Core i5-13400', '16 GB', '512 GB SSD', 'Windows 11 Pro', 78000],
            ['MON', 'Dell P2423H Monitor', 'Dell', 'P2423H', null, null, null, null, 21000],
            ['PRN', 'HP LaserJet Pro M404dn', 'HP', 'M404dn', null, null, null, null, 38000],
            ['UPS', 'APC Back-UPS 1100VA', 'APC', 'BX1100C-IN', null, null, null, null, 9500],
        ];

        $count = 0;
        foreach (Unit::active()->get() as $unit) {
            foreach ($models as $i => [$code, $name, $brand, $model, $cpu, $ram, $disk, $os, $price]) {
                $category = $cat($code);
                if (! $category) {
                    continue;
                }
                $purchase = now()->subMonths(($i + 1) * 5);
                $device = $devices->register($actor, [
                    'device_category_id' => $category->id,
                    'name' => $name, 'brand_id' => Brand::firstOrCreate(['name' => $brand])->id, 'model' => $model,
                    'serial_number' => 'MOCK'.$unit->id.strtoupper(substr(md5($name.$i.$unit->id), 0, 8)),
                    'processor' => $cpu, 'ram' => $ram, 'storage' => $disk, 'operating_system' => $os,
                    'purchase_date' => $purchase->toDateString(), 'purchase_price' => $price,
                    'warranty_start' => $purchase->toDateString(),
                    'warranty_end' => $purchase->copy()->addYears($i % 2 ? 1 : 3)->toDateString(),
                    'supplier_id' => $supplier, 'unit_id' => $unit->id, 'condition' => 'new',
                    'location' => 'IT store', 'invoice_no' => 'MOCK-INV-'.($i + 100),
                ]);
                $count++;

                // A little variety for the dashboard.
                if ($i === 4) {
                    $devices->changeStatus($actor, $device, DeviceStatus::Damaged, 'Mock data: paper feed broken');
                }
            }

            foreach (['LBG' => 15, 'KBD' => 20, 'MOU' => 25, 'PEN' => 10] as $code => $qty) {
                if ($category = $cat($code)) {
                    $stock->receive($actor, $unit, $category, $qty, 'Mock opening stock');
                }
            }
        }

        $this->command?->info("Registered {$count} mock devices and opening stock in ".Unit::active()->count().' units.');
    }
}
