<?php

namespace App\Http\Requests\Master;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class DeviceAccessoryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('device-category.manage');
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['is_active' => $this->boolean('is_active')]);
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:100', Rule::unique('device_accessories', 'name')->ignore($this->route('accessory'))],
            'is_active' => ['boolean'],
        ];
    }
}
