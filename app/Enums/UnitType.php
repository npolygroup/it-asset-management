<?php

namespace App\Enums;

enum UnitType: string
{
    use Concerns\HasOptions;

    case HeadOffice = 'head_office';
    case Unit = 'unit';
    case Factory = 'factory';
    case Branch = 'branch';

    public function label(): string
    {
        return match ($this) {
            self::HeadOffice => 'Head Office',
            self::Unit => 'Unit',
            self::Factory => 'Factory',
            self::Branch => 'Branch',
        };
    }
}
