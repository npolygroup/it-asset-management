<?php

namespace App\Http\Requests\Transaction;

use App\Enums\ReturnCondition;
use App\Enums\TakeoverReason;
use App\Models\Takeover;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Items are keyed by device_assignment id; ownership and state are checked in TakeoverService. */
class TakeoverRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('create', Takeover::class);
    }

    public function rules(): array
    {
        return [
            'employee_id' => ['required', 'integer'],
            'takeover_date' => ['required', 'date', 'before_or_equal:today'],
            'reason' => ['required', Rule::enum(TakeoverReason::class)],
            'remarks' => ['nullable', 'string', 'max:1000'],
            'items' => ['required', 'array', 'min:1', 'max:100'],
            'items.*.return_condition' => ['required', Rule::enum(ReturnCondition::class)],
            'items.*.quantity_returned' => ['nullable', 'integer', 'min:0', 'max:1000'],
            'items.*.damage_details' => ['nullable', 'string', 'max:1000',
                'required_if:items.*.return_condition,damaged'],
            'items.*.needs_repair' => ['nullable', 'boolean'],
            'items.*.remarks' => ['nullable', 'string', 'max:255'],
            'items.*.accessories' => ['nullable', 'array'],
            'items.*.accessories.*' => ['nullable', 'integer', 'min:0', 'max:20'],
        ];
    }

    public function messages(): array
    {
        return [
            'items.required' => 'Select at least one item to take over.',
            'items.*.damage_details.required_if' => 'Describe the damage for items returned damaged.',
            'takeover_date.before_or_equal' => 'The takeover date cannot be in the future.',
        ];
    }
}
