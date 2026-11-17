<?php

namespace App\Policies;

use App\Enums\MaintenanceStatus;
use App\Models\DeviceMaintenance;
use App\Models\User;

class DeviceMaintenancePolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->can('maintenance.view');
    }

    public function view(User $actor, DeviceMaintenance $maintenance): bool
    {
        return $actor->can('maintenance.view') && $actor->accessScope()->allowsUnit($maintenance->unit_id);
    }

    public function create(User $actor): bool
    {
        return $actor->can('maintenance.manage');
    }

    public function update(User $actor, DeviceMaintenance $maintenance): bool
    {
        return $actor->can('maintenance.manage')
            && $actor->accessScope()->allowsUnit($maintenance->unit_id)
            && in_array($maintenance->status, [MaintenanceStatus::Open, MaintenanceStatus::InProgress], true);
    }
}
