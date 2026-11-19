<?php

namespace App\Http\Requests\Asset;

use App\Enums\DeviceCondition;
use App\Models\Device;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Shape validation for device create/update. Scope rules (unit inside the
 * user's scope, department in the unit's organization, serialized category)
 * are enforced in DeviceService.
 */
class DeviceRequest extends FormRequest
{
    public function authorize(): bool
    {
        $device = $this->route('device');

        return $device === null
            ? $this->user()->can('create', Device::class)
            : $this->user()->can('update', $device);
    }

    public function rules(): array
    {
        $device = $this->route('device');

        return [
            'device_category_id' => $device === null ? ['required', 'integer'] : ['prohibited'],
            'serial_number' => ['nullable', 'string', 'max:100', 'regex:'.self::IDENTIFIER_REGEX,
                Rule::unique('devices', 'serial_number')->ignore($device)],
            'asset_tag' => ['nullable', 'string', 'max:50', 'regex:'.self::IDENTIFIER_REGEX,
                Rule::unique('devices', 'asset_tag')->ignore($device)],
            'mac_address' => ['nullable', 'mac_address'],
        ] + self::sharedRules();
    }

    /** Allowed characters for serial numbers and asset tags. */
    public const IDENTIFIER_REGEX = '/^[A-Za-z0-9\-_\/. ]+$/';

    /** Fields that are the same for every device of a batch (also used by bulk registration). */
    public static function sharedRules(): array
    {
        return [
            'name' => ['required', 'string', 'max:150'],
            'brand_id' => ['nullable', 'integer', Rule::exists('brands', 'id')],
            'model' => ['nullable', 'string', 'max:100'],
            'processor' => ['nullable', 'string', 'max:100'],
            'ram' => ['nullable', 'string', 'max:50'],
            'storage' => ['nullable', 'string', 'max:100'],
            'operating_system' => ['nullable', 'string', 'max:100'],
            'purchase_date' => ['nullable', 'date', 'before_or_equal:today'],
            'purchase_price' => ['nullable', 'numeric', 'min:0', 'max:999999999999.99', 'decimal:0,2'],
            'invoice_no' => ['nullable', 'string', 'max:50'],
            'supplier_id' => ['nullable', 'integer', Rule::exists('suppliers', 'id')->whereNull('deleted_at')],
            'warranty_start' => ['nullable', 'date'],
            'warranty_end' => ['nullable', 'date', 'after_or_equal:warranty_start'],
            'unit_id' => ['required', 'integer'],
            'department_id' => ['nullable', 'integer'],
            'location' => ['nullable', 'string', 'max:150'],
            'condition' => ['required', Rule::enum(DeviceCondition::class)],
            'remarks' => ['nullable', 'string', 'max:2000'],
            // Content-sniffed types; SVG/HTML never accepted.
            'image' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'invoice' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:5120'],
        ];
    }

    public function messages(): array
    {
        return [
            'serial_number.unique' => 'Another device already has this serial number.',
            'asset_tag.unique' => 'Another device already has this asset tag.',
            'serial_number.regex' => 'Serial number may contain letters, numbers, spaces and - _ / . only.',
            'image.max' => 'The photo may not be larger than 2 MB.',
            'invoice.max' => 'The invoice may not be larger than 5 MB.',
        ];
    }

    public function attributes(): array
    {
        return ['device_category_id' => 'category', 'brand_id' => 'brand', 'unit_id' => 'unit', 'mac_address' => 'MAC address'];
    }

    /** Validated data without the uploaded files (handled separately). */
    public function deviceData(): array
    {
        return $this->safe()->except(['image', 'invoice']);
    }
}
