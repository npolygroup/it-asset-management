<?php

namespace App\Enums;

enum AssetEvent: string
{
    use Concerns\HasOptions;

    case Registered = 'registered';
    case Updated = 'updated';
    case HandedOver = 'handed_over';
    case TakenOver = 'taken_over';
    case StatusChanged = 'status_changed';
    case MaintenanceOpened = 'maintenance_opened';
    case MaintenanceClosed = 'maintenance_closed';
    case Transferred = 'transferred';
    case Lost = 'lost';
    case Retired = 'retired';
    case Disposed = 'disposed';

    public function label(): string
    {
        return match ($this) {
            self::Registered => 'Registered',
            self::Updated => 'Updated',
            self::HandedOver => 'Handed Over',
            self::TakenOver => 'Taken Over',
            self::StatusChanged => 'Status Changed',
            self::MaintenanceOpened => 'Maintenance Opened',
            self::MaintenanceClosed => 'Maintenance Closed',
            self::Transferred => 'Transferred',
            self::Lost => 'Lost',
            self::Retired => 'Retired',
            self::Disposed => 'Disposed',
        };
    }
}
