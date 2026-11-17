<?php

namespace App\Enums;

enum EmployeeStatus: string
{
    use Concerns\HasOptions;

    case Active = 'active';
    case OnLeave = 'on_leave';
    case Transferred = 'transferred';
    case Resigned = 'resigned';
    case Terminated = 'terminated';

    public function label(): string
    {
        return match ($this) {
            self::Active => 'Active',
            self::OnLeave => 'On Leave',
            self::Transferred => 'Transferred',
            self::Resigned => 'Resigned',
            self::Terminated => 'Terminated',
        };
    }
}
