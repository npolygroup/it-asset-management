<?php

namespace Database\Factories;

use App\Models\Device;
use App\Models\Handover;
use App\Models\HandoverItem;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<HandoverItem> */
class HandoverItemFactory extends Factory
{
    public function definition(): array
    {
        return [
            'handover_id' => Handover::factory(),
            'line_no' => fake()->unique()->numberBetween(1, 30000),
            'device_id' => Device::factory(),
            'device_category_id' => fn (array $a) => Device::withoutGlobalScopes()->find($a['device_id'])->device_category_id,
            'quantity' => 1,
        ];
    }
}
