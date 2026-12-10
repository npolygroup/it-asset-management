<?php

namespace App\Http\Requests\Asset;

use App\Models\Device;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * Bulk registration: shared device fields once, plus a "serials" list with one
 * device per line ("SERIAL" or "SERIAL, ASSET-TAG"). Scope and category rules
 * are enforced in DeviceService, exactly as for single registration.
 */
class BulkDeviceRequest extends FormRequest
{
    public const MAX_LINES = 100;

    /** @var list<array{line: int, serial_number: string, asset_tag: ?string}> */
    private array $lines = [];

    public function authorize(): bool
    {
        return $this->user()->can('create', Device::class);
    }

    public function rules(): array
    {
        return [
            'device_category_id' => ['required', 'integer'],
            'serials' => ['required', 'string', 'max:20000'],
        ] + DeviceRequest::sharedRules();
    }

    public function after(): array
    {
        return [function (Validator $validator) {
            if ($validator->errors()->has('serials')) {
                return;
            }

            foreach ($this->checkLines((string) $this->input('serials')) as $message) {
                $validator->errors()->add('serials', $message);
            }
        }];
    }

    /** Parse the list and return every problem found (empty array = valid). */
    private function checkLines(string $raw): array
    {
        $this->lines = [];
        // Line numbers follow the textarea (blank lines count) so errors point at the right row.
        foreach (preg_split('/\r\n|\r|\n/', $raw) as $i => $text) {
            if (trim($text) === '') {
                continue;
            }
            // Comma, semicolon or tab (two columns copied from Excel) separates serial and asset tag.
            [$serial, $tag] = array_pad(preg_split('/[,;\t]/', $text, 2), 2, null);
            $tag = $tag === null ? null : (strtoupper(trim($tag)) ?: null);
            $this->lines[] = ['line' => $i + 1, 'serial_number' => strtoupper(trim($serial)), 'asset_tag' => $tag];
        }

        if ($this->lines === []) {
            return ['Enter at least one serial number.'];
        }
        if (count($this->lines) > self::MAX_LINES) {
            return ['You can register at most '.self::MAX_LINES.' devices at once.'];
        }

        $existingSerials = $this->existing('serial_number', array_column($this->lines, 'serial_number'));
        $existingTags = $this->existing('asset_tag', array_filter(array_column($this->lines, 'asset_tag')));

        $errors = [];
        $seen = ['serial_number' => [], 'asset_tag' => []];
        foreach ($this->lines as $line) {
            if ($line['serial_number'] === '') {
                $errors[] = "Line {$line['line']}: serial number is missing.";
            }

            foreach (['serial_number' => ['serial', 100, $existingSerials], 'asset_tag' => ['asset tag', 50, $existingTags]] as $field => [$label, $max, $existing]) {
                $value = $line[$field];
                if ($value === null || $value === '') {
                    continue;
                }

                $problem = match (true) {
                    mb_strlen($value) > $max => 'is too long',
                    ! preg_match(DeviceRequest::IDENTIFIER_REGEX, $value) => 'has invalid characters',
                    isset($seen[$field][$value]) => 'is listed twice',
                    isset($existing[$value]) => 'is already registered',
                    default => null,
                };
                $seen[$field][$value] = true;

                if ($problem !== null) {
                    $errors[] = "Line {$line['line']}: {$label} {$value} {$problem}.";
                }
            }
        }

        return $errors;
    }

    /** Values already used by any device, including soft-deleted ones (the unique index covers them). */
    private function existing(string $column, array $values): array
    {
        if ($values === []) {
            return [];
        }

        return Device::withoutGlobalScopes()->withTrashed()->whereIn($column, $values)
            ->pluck($column)->mapWithKeys(fn ($v) => [strtoupper($v) => true])->all();
    }

    /** @return list<array{serial_number: string, asset_tag: ?string}> */
    public function lines(): array
    {
        return array_map(fn ($l) => ['serial_number' => $l['serial_number'], 'asset_tag' => $l['asset_tag']], $this->lines);
    }

    /** Validated shared fields, without the serial list and uploaded files. */
    public function sharedData(): array
    {
        return $this->safe()->except(['serials', 'image', 'invoice']);
    }

    public function messages(): array
    {
        return (new DeviceRequest)->messages();
    }

    public function attributes(): array
    {
        return (new DeviceRequest)->attributes() + ['serials' => 'serial numbers'];
    }
}
