<?php

namespace App\Http\Requests\Admin;

use App\Models\Role;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class RoleRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var Role|null $role */
        $role = $this->route('role');

        return $role === null
            ? $this->user()->can('create', Role::class)
            : $this->user()->can('update', $role);
    }

    public function rules(): array
    {
        $roleId = $this->route('role')?->id;

        return [
            'label' => ['required', 'string', 'max:100', Rule::unique('roles', 'label')->ignore($roleId)],
            'description' => ['nullable', 'string', 'max:255'],
            'level' => ['required', 'integer', 'min:1', 'max:99'],
            'permissions' => ['nullable', 'array'],
            'permissions.*' => ['integer', 'distinct'],
        ];
    }
}
