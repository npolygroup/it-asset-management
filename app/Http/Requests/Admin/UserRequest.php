<?php

namespace App\Http\Requests\Admin;

use App\Models\Employee;
use App\Models\User;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

/**
 * Shape validation for user create/update. Scope and privilege checks
 * (which roles/units/organizations may be granted) live in UserService.
 */
class UserRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var User|null $target */
        $target = $this->route('user');

        return $target === null
            ? $this->user()->can('create', User::class)
            : $this->user()->can('update', $target);
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'username' => strtolower(trim((string) $this->input('username'))),
            'email' => strtolower(trim((string) $this->input('email'))),
            'is_active' => $this->boolean('is_active'),
        ]);
    }

    public function rules(): array
    {
        $target = $this->route('user');
        $userId = $target?->id;

        // Usernames are staff / employee IDs (digits only). Existing non-numeric
        // usernames (e.g. the seeded super admin) stay valid as long as they are not changed.
        $usernameFormat = $target !== null && $this->input('username') === $target->username
            ? 'alpha_dash:ascii'
            : 'digits_between:1,50';

        return [
            'name' => ['required', 'string', 'max:150'],
            'username' => ['required', $usernameFormat, 'max:50', Rule::unique('users', 'username')->ignore($userId)],
            'email' => ['required', 'email:rfc', 'max:150', Rule::unique('users', 'email')->ignore($userId)],
            'employee_id' => [
                'nullable', 'integer',
                Rule::unique('users', 'employee_id')->ignore($userId),
                // Employee must be inside the actor's scope (global scope applies to this query).
                function (string $attribute, mixed $value, Closure $fail) {
                    if (! Employee::whereKey($value)->exists()) {
                        $fail('The selected employee is invalid.');
                    }
                },
            ],
            'is_active' => ['boolean'],
            'password' => $userId === null ? ['nullable', 'confirmed', 'string', 'size:6'] : ['prohibited'],
            'roles' => ['required', 'array', 'min:1'],
            'roles.*' => ['integer', 'distinct'],
            'units' => ['nullable', 'array'],
            'units.*' => ['integer', 'distinct'],
            'organizations' => ['nullable', 'array'],
            'organizations.*' => ['integer', 'distinct'],
        ];
    }

    public function attributes(): array
    {
        return ['employee_id' => 'linked employee', 'username' => 'staff / employee ID', 'password' => 'temporary password'];
    }
}
