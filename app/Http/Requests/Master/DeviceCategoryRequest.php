<?php

namespace App\Http\Requests\Master;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class DeviceCategoryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('device-category.manage');
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'code' => strtoupper(trim((string) $this->input('code'))),
            'is_serialized' => $this->boolean('is_serialized'),
            'has_specs' => $this->boolean('has_specs'),
            'is_active' => $this->boolean('is_active'),
        ]);
    }

    public function rules(): array
    {
        $category = $this->route('device_category');

        return [
            'code' => ['required', 'string', 'min:2', 'max:10', 'regex:/^[A-Z0-9]+$/', Rule::unique('device_categories', 'code')->ignore($category)],
            'name' => ['required', 'string', 'max:100', Rule::unique('device_categories', 'name')->ignore($category)],
            'is_serialized' => ['boolean'],
            'has_specs' => ['boolean'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:65535'],
            'is_active' => ['boolean'],
        ];
    }

    public function messages(): array
    {
        return ['code.regex' => 'Code may only contain capital letters and numbers (it prefixes asset IDs).'];
    }
}
