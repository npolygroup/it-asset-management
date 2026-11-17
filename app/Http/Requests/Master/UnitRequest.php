<?php

namespace App\Http\Requests\Master;

use App\Enums\UnitType;
use App\Models\Unit;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UnitRequest extends FormRequest
{
    public function authorize(): bool
    {
        $unit = $this->route('unit');

        return $unit === null ? $this->user()->can('create', Unit::class) : $this->user()->can('update', $unit);
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['code' => strtoupper(trim((string) $this->input('code'))), 'is_active' => $this->boolean('is_active')]);
    }

    public function rules(): array
    {
        $unit = $this->route('unit');
        $orgId = $unit?->organization_id ?? $this->integer('organization_id');

        return [
            'organization_id' => $unit === null ? [
                'required', 'integer', 'exists:organizations,id',
                // Never trust the submitted organization: it must be one the user manages.
                function (string $attribute, mixed $value, Closure $fail) {
                    if (! $this->user()->accessScope()->managesOrganization((int) $value)) {
                        $fail('You cannot add units to this organization.');
                    }
                },
            ] : ['prohibited'],
            'code' => ['required', 'string', 'max:20', 'regex:/^[A-Z0-9\-]+$/',
                Rule::unique('units', 'code')->where('organization_id', $orgId)->ignore($unit)],
            'name' => ['required', 'string', 'max:150'],
            'type' => ['required', Rule::enum(UnitType::class)],
            'address' => ['nullable', 'string', 'max:255'],
            'is_active' => ['boolean'],
        ];
    }
}
