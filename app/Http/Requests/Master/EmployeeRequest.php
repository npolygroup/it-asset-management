<?php

namespace App\Http\Requests\Master;

use App\Models\Employee;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Shape validation for employees. Scope rules (unit in the user's scope and in the
 * selected organization, department in that organization) are enforced in EmployeeService.
 */
class EmployeeRequest extends FormRequest
{
    public function authorize(): bool
    {
        $employee = $this->route('employee');

        return $employee === null
            ? $this->user()->can('create', Employee::class)
            : $this->user()->can('update', $employee);
    }

    protected function prepareForValidation(): void
    {
        $this->merge(array_map(
            fn ($v) => is_string($v) ? trim($v) : $v,
            $this->only(['employee_code', 'name', 'email', 'mobile', 'pabx', 'floor', 'ip_address'])
        ));
    }

    public function rules(): array
    {
        $employee = $this->route('employee');

        return [
            // Soft-deleted employees keep their code reserved (the DB index is unique).
            'employee_code' => ['required', 'string', 'max:30', 'regex:/^[A-Za-z0-9\-]+$/', Rule::unique('employees', 'employee_code')->ignore($employee?->id)],
            'name' => ['required', 'string', 'max:150'],
            'designation' => ['nullable', 'string', 'max:100'],
            'organization_id' => ['required', 'integer'],
            'unit_id' => ['required', 'integer'],
            'department_id' => ['nullable', 'integer'],
            'reporting_manager_id' => [
                'nullable', 'integer',
                Rule::notIn([$employee?->id]),
                // Scoped query: managers from other units are invisible → invalid.
                function (string $attribute, mixed $value, Closure $fail) {
                    if (! Employee::whereKey($value)->exists()) {
                        $fail('The selected reporting manager is invalid.');
                    }
                },
            ],
            'email' => ['nullable', 'email:rfc', 'max:150'],
            'mobile' => ['nullable', 'string', 'max:20', 'regex:/^[0-9+\-\s()]+$/'],
            'pabx' => ['nullable', 'string', 'max:20'],
            'floor' => ['nullable', 'string', 'max:30'],
            'working_zone' => ['nullable', 'string', 'max:100'],
            'ip_address' => ['nullable', 'ip'],
            'joining_date' => ['nullable', 'date', 'before_or_equal:today'],
            'end_date' => ['nullable', 'date', 'after_or_equal:joining_date'],
        ];
    }

    public function messages(): array
    {
        return [
            'employee_code.regex' => 'Employee ID may only contain letters, numbers and dashes.',
            'employee_code.unique' => 'An employee with this ID already exists.',
            'mobile.regex' => 'Enter a valid phone number.',
        ];
    }

    public function attributes(): array
    {
        return ['employee_code' => 'employee ID', 'organization_id' => 'organization', 'unit_id' => 'unit', 'department_id' => 'department', 'ip_address' => 'IP address'];
    }
}
