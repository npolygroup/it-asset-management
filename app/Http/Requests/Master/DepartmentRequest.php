<?php

namespace App\Http\Requests\Master;

use App\Models\Department;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class DepartmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        $dept = $this->route('department');

        return $dept === null ? $this->user()->can('create', Department::class) : $this->user()->can('update', $dept);
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['code' => strtoupper(trim((string) $this->input('code'))), 'is_active' => $this->boolean('is_active')]);
    }

    public function rules(): array
    {
        $dept = $this->route('department');
        $orgId = $dept?->organization_id ?? $this->integer('organization_id');

        return [
            'organization_id' => $dept === null ? [
                'required', 'integer',
                function (string $attribute, mixed $value, Closure $fail) {
                    if (! $this->user()->accessScope()->allowsOrganization((int) $value)) {
                        $fail('The selected organization is invalid.');
                    }
                },
            ] : ['prohibited'],
            'code' => ['required', 'string', 'max:20', 'regex:/^[A-Z0-9\-]+$/',
                Rule::unique('departments', 'code')->where('organization_id', $orgId)->ignore($dept)],
            'name' => ['required', 'string', 'max:150',
                Rule::unique('departments', 'name')->where('organization_id', $orgId)->whereNull('deleted_at')->ignore($dept)],
            'is_active' => ['boolean'],
        ];
    }
}
