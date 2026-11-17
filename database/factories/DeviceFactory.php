<?php

namespace Database\Factories;

use App\Enums\DeviceCondition;
use App\Enums\DeviceStatus;
use App\Models\Device;
use App\Models\DeviceCategory;
use App\Models\Unit;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Device> */
class DeviceFactory extends Factory
{
    public function definition(): array
    {
        return [
            'asset_code' => 'TST-'.fake()->unique()->numerify('######'),
            'name' => fake()->randomElement(['Dell Latitude 5440', 'HP ProBook 450', 'Lenovo ThinkCentre M70']),
            'device_category_id' => DeviceCategory::factory(),
            'brand_id' => null,
            'model' => strtoupper(fake()->bothify('??-####')),
            'serial_number' => strtoupper(fake()->unique()->bothify('SN########??')),
            'unit_id' => Unit::factory(),
            'organization_id' => fn (array $attrs) => Unit::find($attrs['unit_id'])->organization_id,
            'condition' => DeviceCondition::New,
            'status' => DeviceStatus::Available,
        ];
    }

    public function forUnit(Unit $unit): static
    {
        return $this->state(fn () => ['unit_id' => $unit->id, 'organization_id' => $unit->organization_id]);
    }
}
