<?php

namespace App\Policies;

use App\Enums\DeviceStatus;
use App\Models\Device;
use App\Models\User;

/** Route-model binding is already unit-scoped (other units → 404); scope is re-checked as defence in depth. */
class DevicePolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->can('device.view');
    }

    public function view(User $actor, Device $device): bool
    {
        return $actor->can('device.view') && $actor->accessScope()->allowsUnit($device->unit_id);
    }

    public function create(User $actor): bool
    {
        return $actor->can('device.create');
    }

    public function update(User $actor, Device $device): bool
    {
        return $actor->can('device.update')
            && $actor->accessScope()->allowsUnit($device->unit_id)
            && $device->status !== DeviceStatus::Disposed;
    }

    /** May the actor move this device into $target manually? */
    public function changeStatus(User $actor, Device $device, DeviceStatus $target): bool
    {
        return $actor->accessScope()->allowsUnit($device->unit_id)
            && in_array($target, $device->status->manualTargets(), true)
            && $actor->can($target->permission());
    }

    /** Statuses offered on the device page. @return list<DeviceStatus> */
    public static function targetsFor(User $actor, Device $device): array
    {
        return array_values(array_filter(
            $device->status->manualTargets(),
            fn (DeviceStatus $t) => $actor->can($t->permission()),
        ));
    }

    public function delete(User $actor, Device $device): bool
    {
        return $actor->can('device.delete') && $actor->accessScope()->allowsUnit($device->unit_id);
    }
}
