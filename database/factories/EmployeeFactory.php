<?php

namespace Database\Factories;

use App\Models\Employee;
use App\Models\Unit;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Employee> */
class EmployeeFactory extends Factory
{
    public function definition(): array
    {
        return [
            'employee_code' => (string) fake()->unique()->numberBetween(10000, 99999),
            'name' => fake()->name(),
            'designation' => fake()->jobTitle(),
            'unit_id' => Unit::factory(),
            'organization_id' => fn (array $attrs) => Unit::find($attrs['unit_id'])->organization_id,
            'email' => fake()->unique()->safeEmail(),
            'mobile' => '017'.fake()->numerify('########'),
            'joining_date' => fake()->dateTimeBetween('-5 years')->format('Y-m-d'),
        ];
    }

    public function forUnit(Unit $unit): static
    {
        return $this->state(fn () => ['unit_id' => $unit->id, 'organization_id' => $unit->organization_id]);
    }
}
