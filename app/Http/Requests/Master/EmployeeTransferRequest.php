<?php

namespace App\Http\Requests\Master;

use Illuminate\Foundation\Http\FormRequest;

class EmployeeTransferRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('transfer', $this->route('employee'));
    }

    public function rules(): array
    {
        return [
            'to_unit_id' => ['required', 'integer'],
            'to_department_id' => ['nullable', 'integer'],
            'effective_date' => ['required', 'date'],
            'reason' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function attributes(): array
    {
        return ['to_unit_id' => 'new unit', 'to_department_id' => 'new department'];
    }
}
