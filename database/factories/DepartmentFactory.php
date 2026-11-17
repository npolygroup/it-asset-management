<?php

namespace Database\Factories;

use App\Models\Department;
use App\Models\Organization;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Department> */
class DepartmentFactory extends Factory
{
    public function definition(): array
    {
        return [
            'organization_id' => Organization::factory(),
            'code' => 'D'.fake()->unique()->numberBetween(1, 99999),
            'name' => fake()->unique()->jobTitle(),
            'is_active' => true,
        ];
    }
}
