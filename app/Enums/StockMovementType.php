<?php

namespace App\Enums;

enum StockMovementType: string
{
    use Concerns\HasOptions;

    case Receive = 'receive';
    case Issue = 'issue';
    case Return = 'return';
    case AdjustIn = 'adjust_in';
    case AdjustOut = 'adjust_out';
    case WriteOff = 'write_off';

    public function label(): string
    {
        return match ($this) {
            self::Receive => 'Stock Received',
            self::Issue => 'Issued (Handover)',
            self::Return => 'Returned (Takeover)',
            self::AdjustIn => 'Adjustment (+)',
            self::AdjustOut => 'Adjustment (-)',
            self::WriteOff => 'Write-off',
        };
    }
}
