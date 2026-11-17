<?php

namespace Database\Factories;

use App\Enums\UnitType;
use App\Models\Organization;
use App\Models\Unit;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Unit> */
class UnitFactory extends Factory
{
    public function definition(): array
    {
        return [
            'organization_id' => Organization::factory(),
            'code' => 'U'.fake()->unique()->numberBetween(1, 99999),
            'name' => 'Unit '.fake()->unique()->numberBetween(1, 99999),
            'type' => UnitType::Unit,
            'is_active' => true,
        ];
    }
}
