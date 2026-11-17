<?php

namespace Database\Factories;

use App\Models\DeviceCategory;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<DeviceCategory> */
class DeviceCategoryFactory extends Factory
{
    public function definition(): array
    {
        return [
            // "Z" prefix: never collides with real/seeded codes such as LAP or PC used in tests.
            'code' => 'Z'.strtoupper(fake()->unique()->lexify('???')),
            'name' => 'Category '.fake()->unique()->numberBetween(1, 99999),
            'is_serialized' => true,
            'has_specs' => false,
            'is_active' => true,
        ];
    }
}
