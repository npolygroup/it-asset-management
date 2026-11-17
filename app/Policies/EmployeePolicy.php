<?php

namespace App\Policies;

use App\Models\Employee;
use App\Models\User;

/** Route-model binding is already scoped (out-of-scope → 404); scope is re-checked here as defence in depth. */
class EmployeePolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->can('employee.view');
    }

    public function view(User $actor, Employee $employee): bool
    {
        return $actor->can('employee.view') && $actor->accessScope()->allowsUnit($employee->unit_id);
    }

    public function create(User $actor): bool
    {
        return $actor->can('employee.create');
    }

    public function update(User $actor, Employee $employee): bool
    {
        return $actor->can('employee.update') && $actor->accessScope()->allowsUnit($employee->unit_id);
    }

    public function transfer(User $actor, Employee $employee): bool
    {
        return $actor->can('employee.transfer') && $actor->accessScope()->allowsUnit($employee->unit_id);
    }

    public function changeStatus(User $actor, Employee $employee): bool
    {
        return $this->transfer($actor, $employee);
    }
}
