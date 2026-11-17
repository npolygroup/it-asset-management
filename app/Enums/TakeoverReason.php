<?php

namespace App\Enums;

enum TakeoverReason: string
{
    use Concerns\HasOptions;

    case Resignation = 'resignation';
    case Transfer = 'transfer';
    case Replacement = 'replacement';
    case Repair = 'repair';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Resignation => 'Resignation',
            self::Transfer => 'Transfer',
            self::Replacement => 'Replacement',
            self::Repair => 'Repair',
            self::Other => 'Other',
        };
    }
}
