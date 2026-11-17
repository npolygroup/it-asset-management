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
        $userId = $this->route('user')?->id;

        return [
            'name' => ['required', 'string', 'max:150'],
            'username' => ['required', 'alpha_dash:ascii', 'min:3', 'max:50', Rule::unique('users', 'username')->ignore($userId)],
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
            'password' => $userId === null ? ['nullable', 'confirmed', Password::defaults()] : ['prohibited'],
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
        return ['employee_id' => 'linked employee'];
    }
}
