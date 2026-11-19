<?php

namespace App\Services\Asset;

use App\Enums\AssetEvent;
use App\Enums\AttachmentCategory;
use App\Enums\DeviceCondition;
use App\Enums\DeviceStatus;
use App\Models\Department;
use App\Models\Device;
use App\Models\DeviceCategory;
use App\Models\Unit;
use App\Models\User;
use App\Services\Support\AttachmentService;
use App\Services\Support\ReferenceNumberGenerator;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class DeviceService
{
    public function __construct(
        private readonly ReferenceNumberGenerator $numbers,
        private readonly AssetHistoryRecorder $history,
        private readonly AttachmentService $attachments,
    ) {}

    public function register(User $actor, array $data, ?UploadedFile $image = null, ?UploadedFile $invoice = null): Device
    {
        $unit = $this->assertUnit($actor, (int) $data['unit_id']);
        $this->assertDepartment($unit, $data['department_id'] ?? null);

        $category = DeviceCategory::active()->find($data['device_category_id']);
        if ($category === null || ! $category->is_serialized) {
            throw ValidationException::withMessages([
                'device_category_id' => 'Choose an active serialized category. Quantity items are added under Item stock.',
            ]);
        }

        return DB::transaction(function () use ($actor, $data, $unit, $category, $image, $invoice) {
            $device = new Device($this->clean($data, $category));
            // Ownership always follows the unit; status starts Available (never taken from input).
            $device->organization_id = $unit->organization_id;
            $device->forceFill([
                'asset_code' => $this->numbers->assetCode($unit->organization_id, $unit->organization->code, $category->code),
                'status' => DeviceStatus::Available,
            ])->save();

            $this->history->record($device, AssetEvent::Registered, "Registered in {$unit->name}", $actor, to: DeviceStatus::Available);
            $this->storeFiles($actor, $device, $image, $invoice);

            activity('asset')->causedBy($actor)->performedOn($device)->event('device_registered')
                ->log("Registered device {$device->asset_code}");

            return $device;
        });
    }

    /**
     * Register one device per line with the same shared details. All or nothing:
     * any failure rolls back every device of the batch.
     *
     * @param  list<array{serial_number: string, asset_tag: ?string}>  $lines
     * @return Collection<int, Device>
     */
    public function registerMany(User $actor, array $shared, array $lines, ?UploadedFile $image = null, ?UploadedFile $invoice = null): Collection
    {
        return DB::transaction(fn () => collect($lines)
            ->map(fn (array $line) => $this->register($actor, array_merge($shared, $line), $image, $invoice)));
    }

    public function update(User $actor, Device $device, array $data, ?UploadedFile $image = null, ?UploadedFile $invoice = null): Device
    {
        unset($data['device_category_id'], $data['organization_id']); // category fixes the asset code prefix

        $targetUnit = $device->unit;
        if (isset($data['unit_id']) && (int) $data['unit_id'] !== $device->unit_id) {
            if (! $device->status->allowsRelocation()) {
                throw ValidationException::withMessages(['unit_id' => "A device that is {$device->status->label()} cannot change unit."]);
            }
            $targetUnit = $this->assertUnit($actor, (int) $data['unit_id']);
        }
        $this->assertDepartment($targetUnit, $data['department_id'] ?? null);

        return DB::transaction(function () use ($actor, $device, $data, $targetUnit, $image, $invoice) {
            $fromUnit = $device->unit;
            $device->fill($this->clean($data, $device->category));
            $device->organization_id = $targetUnit->organization_id;
            $changed = array_keys($device->getDirty());
            $device->save();

            if ($fromUnit->id !== $targetUnit->id) {
                $this->history->record($device, AssetEvent::Transferred, "Moved from {$fromUnit->name} to {$targetUnit->name}", $actor,
                    meta: ['from_unit_id' => $fromUnit->id, 'to_unit_id' => $targetUnit->id]);
            } elseif ($changed !== []) {
                $this->history->record($device, AssetEvent::Updated, 'Details updated', $actor, meta: ['fields' => $changed]);
            }

            $this->storeFiles($actor, $device, $image, $invoice);

            activity('asset')->causedBy($actor)->performedOn($device)->event('device_updated')
                ->withProperties(['changed_fields' => $changed])->log("Updated device {$device->asset_code}");

            return $device;
        });
    }

    public function changeStatus(User $actor, Device $device, DeviceStatus $target, string $reason): Device
    {
        return DB::transaction(function () use ($actor, $device, $target, $reason) {
            // Re-read under lock so a concurrent handover cannot slip in between check and update.
            $locked = Device::whereKey($device->id)->lockForUpdate()->firstOrFail();
            $from = $locked->status;

            if (! in_array($target, $from->manualTargets(), true)) {
                throw ValidationException::withMessages([
                    'status' => "A device that is {$from->label()} cannot be marked {$target->label()} here.",
                ]);
            }

            $locked->forceFill([
                'status' => $target,
                'condition' => $target === DeviceStatus::Damaged ? DeviceCondition::Damaged : $locked->condition,
            ])->save();

            $this->history->record($locked, $target->event(), "Marked {$target->label()}: {$reason}", $actor, $from, $target,
                meta: ['reason' => $reason]);

            activity('asset')->causedBy($actor)->performedOn($locked)->event('device_status_changed')
                ->withProperties(['from' => $from->value, 'to' => $target->value, 'reason' => $reason])
                ->log("Device {$locked->asset_code} marked {$target->label()}");

            return $locked;
        });
    }

    public function delete(User $actor, Device $device): void
    {
        if ($device->hasTransactionHistory()) {
            throw ValidationException::withMessages([
                'device' => 'This device has handover or maintenance history and cannot be deleted. Retire or dispose of it instead.',
            ]);
        }

        activity('asset')->causedBy($actor)->performedOn($device)->event('device_deleted')
            ->log("Deleted device {$device->asset_code}");

        $device->delete(); // soft delete: asset history stays intact
    }

    // ---------------------------------------------------------------------

    /** Drop spec fields for categories without specs; normalise identifiers. */
    private function clean(array $data, DeviceCategory $category): array
    {
        if (! $category->has_specs) {
            foreach (['processor', 'ram', 'storage', 'operating_system'] as $field) {
                $data[$field] = null;
            }
        }

        foreach (['serial_number', 'asset_tag', 'mac_address'] as $field) {
            if (isset($data[$field])) {
                $data[$field] = strtoupper(trim($data[$field])) ?: null;
            }
        }

        return array_intersect_key($data, array_flip((new Device)->getFillable()));
    }

    private function storeFiles(User $actor, Device $device, ?UploadedFile $image, ?UploadedFile $invoice): void
    {
        if ($image) {
            $this->attachments->store($device, $image, AttachmentCategory::Image, $actor);
        }
        if ($invoice) {
            $this->attachments->store($device, $invoice, AttachmentCategory::Invoice, $actor);
        }
    }

    private function assertUnit(User $actor, int $unitId): Unit
    {
        $unit = Unit::visibleTo($actor)->active()->with('organization')->find($unitId);

        if ($unit === null) {
            throw ValidationException::withMessages(['unit_id' => 'The selected unit is invalid.']);
        }

        return $unit;
    }

    private function assertDepartment(Unit $unit, mixed $departmentId): void
    {
        if ($departmentId === null || $departmentId === '') {
            return;
        }

        $valid = Department::withoutGlobalScopes()->whereKey($departmentId)->where('organization_id', $unit->organization_id)->exists();

        if (! $valid) {
            throw ValidationException::withMessages(['department_id' => 'The department does not belong to the selected unit\'s organization.']);
        }
    }
}
