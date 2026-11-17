<?php

namespace Database\Factories;

use App\Enums\TransactionStatus;
use App\Models\Employee;
use App\Models\Handover;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Handover> */
class HandoverFactory extends Factory
{
    public function definition(): array
    {
        return [
            'reference_no' => 'HO-TEST-'.fake()->unique()->numerify('######'),
            'employee_id' => Employee::factory(),
            'organization_id' => fn (array $a) => Employee::withoutGlobalScopes()->find($a['employee_id'])->organization_id,
            'unit_id' => fn (array $a) => Employee::withoutGlobalScopes()->find($a['employee_id'])->unit_id,
            'employee_snapshot' => [],
            'handover_date' => now()->toDateString(),
            'status' => TransactionStatus::Completed,
            'handed_over_by' => User::factory(),
        ];
    }
}
