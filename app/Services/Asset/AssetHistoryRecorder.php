<?php

namespace App\Services\Asset;

use App\Enums\AssetEvent;
use App\Enums\DeviceStatus;
use App\Models\AssetHistory;
use App\Models\Device;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/** The only writer of the append-only asset_histories ledger. */
class AssetHistoryRecorder
{
    public function record(
        Device $device,
        AssetEvent $event,
        string $description,
        ?User $actor,
        ?DeviceStatus $from = null,
        ?DeviceStatus $to = null,
        ?Model $reference = null,
        ?int $employeeId = null,
        array $meta = [],
    ): AssetHistory {
        $history = (new AssetHistory)->forceFill([
            'device_id' => $device->id,
            'event' => $event,
            'from_status' => $from,
            'to_status' => $to,
            'employee_id' => $employeeId,
            'organization_id' => $device->organization_id,
            'unit_id' => $device->unit_id,
            'reference_type' => $reference?->getMorphClass(),
            'reference_id' => $reference?->getKey(),
            'description' => mb_substr($description, 0, 255),
            'meta' => $meta ?: null,
            'performed_by' => $actor?->id,
            'occurred_at' => now(),
        ]);
        $history->save();

        return $history;
    }
}
