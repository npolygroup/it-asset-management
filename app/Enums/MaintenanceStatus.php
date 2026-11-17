<?php

namespace App\Enums;

enum MaintenanceStatus: string
{
    use Concerns\HasOptions;

    case Open = 'open';
    case InProgress = 'in_progress';
    case Completed = 'completed';
    case Unrepairable = 'unrepairable';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Open => 'Open',
            self::InProgress => 'In Progress',
            self::Completed => 'Completed',
            self::Unrepairable => 'Unrepairable',
            self::Cancelled => 'Cancelled',
        };
    }
}
