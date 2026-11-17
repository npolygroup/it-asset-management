<?php

namespace App\Services\Asset;

use App\Enums\AssetEvent;
use App\Enums\DeviceCondition;
use App\Enums\DeviceStatus;
use App\Enums\MaintenanceStatus;
use App\Models\Device;
use App\Models\DeviceMaintenance;
use App\Models\TakeoverItem;
use App\Models\User;
use App\Services\Support\ReferenceNumberGenerator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Repair lifecycle. Opening puts the device Under Maintenance; closing returns it
 * to Available (repaired), Damaged (unrepairable) or its previous status (cancelled).
 */
class MaintenanceService
{
    public function __construct(
        private readonly ReferenceNumberGenerator $numbers,
        private readonly AssetHistoryRecorder $history,
    ) {}

    public function open(User $actor, Device $device, array $data, ?TakeoverItem $fromTakeover = null): DeviceMaintenance
    {
        return DB::transaction(function () use ($actor, $device, $data, $fromTakeover) {
            $locked = Device::whereKey($device->id)->lockForUpdate()->with('organization')->firstOrFail();
            $from = $locked->status;

            // Assigned devices go to repair through a takeover (Phase 5), which passes $fromTakeover.
            $allowed = $fromTakeover ? [DeviceStatus::Assigned, DeviceStatus::Available, DeviceStatus::Damaged]
                : [DeviceStatus::Available, DeviceStatus::Damaged];
            if (! in_array($from, $allowed, true)) {
                throw ValidationException::withMessages([
                    'device_id' => "A device that is {$from->label()} cannot be sent for maintenance.",
                ]);
            }

            $maintenance = new DeviceMaintenance($data);
            $maintenance->forceFill([
                'reference_no' => $this->numbers->yearly($locked->organization_id, $locked->organization->code, 'maintenance', 'MT'),
                'device_id' => $locked->id,
                'takeover_item_id' => $fromTakeover?->id,
                'organization_id' => $locked->organization_id,
                'unit_id' => $locked->unit_id,
                'status' => MaintenanceStatus::Open,
                'status_before' => $fromTakeover ? DeviceStatus::Available : $from,
            ])->save();

            $locked->forceFill(['status' => DeviceStatus::UnderMaintenance])->save();

            $this->history->record($locked, AssetEvent::MaintenanceOpened, "Sent for maintenance ({$maintenance->reference_no})",
                $actor, $from, DeviceStatus::UnderMaintenance, $maintenance);

            activity('maintenance')->causedBy($actor)->performedOn($maintenance)->event('maintenance_opened')
                ->log("Opened maintenance {$maintenance->reference_no} for {$locked->asset_code}");

            return $maintenance;
        });
    }

    public function updateDetails(User $actor, DeviceMaintenance $maintenance, array $data): DeviceMaintenance
    {
        $this->assertOpen($maintenance);

        $maintenance->fill(array_intersect_key($data, array_flip($maintenance->getFillable())));
        if ($maintenance->status === MaintenanceStatus::Open && ($data['mark_in_progress'] ?? false)) {
            $maintenance->status = MaintenanceStatus::InProgress;
        }
        $maintenance->save();

        activity('maintenance')->causedBy($actor)->performedOn($maintenance)->event('maintenance_updated')
            ->log("Updated maintenance {$maintenance->reference_no}");

        return $maintenance;
    }

    /** @param  'repaired'|'unrepairable'  $outcome */
    public function close(User $actor, DeviceMaintenance $maintenance, string $outcome, array $data): DeviceMaintenance
    {
        return DB::transaction(function () use ($actor, $maintenance, $outcome, $data) {
            $locked = DeviceMaintenance::whereKey($maintenance->id)->lockForUpdate()->firstOrFail();
            $this->assertOpen($locked);
            $device = Device::whereKey($locked->device_id)->lockForUpdate()->firstOrFail();

            [$status, $deviceStatus, $condition] = $outcome === 'repaired'
                ? [MaintenanceStatus::Completed, DeviceStatus::Available, DeviceCondition::Good]
                : [MaintenanceStatus::Unrepairable, DeviceStatus::Damaged, DeviceCondition::Damaged];

            $locked->fill(array_intersect_key($data, array_flip(['resolution', 'cost'])));
            $locked->forceFill(['status' => $status, 'completed_at' => $data['completed_at'] ?? now()->toDateString()])->save();

            $device->forceFill(['status' => $deviceStatus, 'condition' => $condition])->save();

            $this->history->record($device, AssetEvent::MaintenanceClosed,
                "Maintenance {$locked->reference_no} closed: {$status->label()}", $actor,
                DeviceStatus::UnderMaintenance, $deviceStatus, $locked, meta: ['cost' => $locked->cost]);

            activity('maintenance')->causedBy($actor)->performedOn($locked)->event('maintenance_closed')
                ->log("Closed maintenance {$locked->reference_no} ({$status->label()})");

            return $locked;
        });
    }

    public function cancel(User $actor, DeviceMaintenance $maintenance, string $reason): DeviceMaintenance
    {
        return DB::transaction(function () use ($actor, $maintenance, $reason) {
            $locked = DeviceMaintenance::whereKey($maintenance->id)->lockForUpdate()->firstOrFail();
            $this->assertOpen($locked);
            $device = Device::whereKey($locked->device_id)->lockForUpdate()->firstOrFail();

            $locked->forceFill(['status' => MaintenanceStatus::Cancelled, 'resolution' => $reason])->save();
            $device->forceFill(['status' => $locked->status_before])->save();

            $this->history->record($device, AssetEvent::MaintenanceClosed, "Maintenance {$locked->reference_no} cancelled: {$reason}",
                $actor, DeviceStatus::UnderMaintenance, $locked->status_before, $locked);

            activity('maintenance')->causedBy($actor)->performedOn($locked)->event('maintenance_cancelled')
                ->log("Cancelled maintenance {$locked->reference_no}");

            return $locked;
        });
    }

    private function assertOpen(DeviceMaintenance $maintenance): void
    {
        if (! in_array($maintenance->status, [MaintenanceStatus::Open, MaintenanceStatus::InProgress], true)) {
            throw ValidationException::withMessages(['maintenance' => 'This maintenance record is already closed.']);
        }
    }
}
