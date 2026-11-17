<?php

namespace App\Enums;

enum AssignmentStatus: string
{
    use Concerns\HasOptions;

    case Active = 'active';
    case Returned = 'returned';
    case Lost = 'lost';

    public function label(): string
    {
        return match ($this) {
            self::Active => 'Active',
            self::Returned => 'Returned',
            self::Lost => 'Lost',
        };
    }
}
