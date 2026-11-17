<?php

namespace App\Enums;

enum DeviceStatus: string
{
    use Concerns\HasOptions;

    case Available = 'available';
    case Assigned = 'assigned';
    case UnderMaintenance = 'under_maintenance';
    case Damaged = 'damaged';
    case Lost = 'lost';
    case Retired = 'retired';
    case Disposed = 'disposed';

    public function label(): string
    {
        return match ($this) {
            self::Available => 'Available',
            self::Assigned => 'Assigned',
            self::UnderMaintenance => 'Under Maintenance',
            self::Damaged => 'Damaged',
            self::Lost => 'Lost',
            self::Retired => 'Retired',
            self::Disposed => 'Disposed',
        };
    }

    public function tone(): string
    {
        return match ($this) {
            self::Available => 'green',
            self::Assigned => 'brand',
            self::UnderMaintenance => 'amber',
            self::Damaged, self::Lost => 'red',
            self::Retired, self::Disposed => 'slate',
        };
    }

    /** Business Rules 2 & 14: only Available devices can be handed over. */
    public function isAssignable(): bool
    {
        return $this === self::Available;
    }

    /**
     * Status changes a user may make directly from the device page.
     * Assigned ↔ Available happens only through handover/takeover, and
     * Under Maintenance only through the maintenance module.
     *
     * @return list<self>
     */
    public function manualTargets(): array
    {
        return match ($this) {
            self::Available => [self::Damaged, self::Lost, self::Retired],
            self::Damaged => [self::Available, self::Lost, self::Retired, self::Disposed],
            self::Lost => [self::Available, self::Disposed],
            self::Retired => [self::Available, self::Disposed],
            default => [],
        };
    }

    /** Permission required to move a device INTO this status manually. */
    public function permission(): string
    {
        return match ($this) {
            self::Retired => 'device.retire',
            self::Disposed => 'device.dispose',
            default => 'device.change-status',
        };
    }

    /** Asset history event recorded when a device moves INTO this status manually. */
    public function event(): AssetEvent
    {
        return match ($this) {
            self::Lost => AssetEvent::Lost,
            self::Retired => AssetEvent::Retired,
            self::Disposed => AssetEvent::Disposed,
            default => AssetEvent::StatusChanged,
        };
    }

    /** Unit/department can only change while the device is not out with someone or at a vendor. */
    public function allowsRelocation(): bool
    {
        return ! in_array($this, [self::Assigned, self::UnderMaintenance], true);
    }
}
