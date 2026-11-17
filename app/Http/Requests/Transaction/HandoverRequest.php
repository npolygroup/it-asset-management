<?php

namespace App\Http\Requests\Transaction;

use App\Enums\DeviceCondition;
use App\Models\Handover;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Shape validation; scope, availability and stock checks live in HandoverService. */
class HandoverRequest extends FormRequest
{
    public function authorize(): bool
    {
        $handover = $this->route('handover');

        return $handover === null
            ? $this->user()->can('create', Handover::class)
            : $this->user()->can('update', $handover);
    }

    public function rules(): array
    {
        return [
            'employee_id' => ['required', 'integer'],
            'handover_date' => ['required', 'date', 'before_or_equal:today'],
            'remarks' => ['nullable', 'string', 'max:1000'],
            'action' => ['required', 'in:draft,complete'],
            'items' => ['required', 'array', 'min:1', 'max:50'],
            'items.*.type' => ['required', 'in:device,stock'],
            'items.*.device_id' => ['required_if:items.*.type,device', 'nullable', 'integer'],
            'items.*.device_category_id' => ['required_if:items.*.type,stock', 'nullable', 'integer'],
            'items.*.quantity' => ['required_if:items.*.type,stock', 'nullable', 'integer', 'min:1', 'max:1000'],
            'items.*.description' => ['nullable', 'string', 'max:255'],
            'items.*.model_name' => ['nullable', 'string', 'max:100'],
            'items.*.condition' => ['nullable', Rule::enum(DeviceCondition::class)],
            'items.*.remarks' => ['nullable', 'string', 'max:255'],
            'items.*.accessories' => ['nullable', 'array', 'max:20'],
            'items.*.accessories.*' => ['nullable', 'integer', 'min:0', 'max:20'],
        ];
    }

    public function messages(): array
    {
        return [
            'items.required' => 'Add at least one device or stock item.',
            'employee_id.required' => 'Search for the employee first.',
            'handover_date.before_or_equal' => 'The handover date cannot be in the future.',
        ];
    }
}
