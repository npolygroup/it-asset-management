<?php

namespace App\Enums;

enum ReturnCondition: string
{
    use Concerns\HasOptions;

    case Good = 'good';
    case Fair = 'fair';
    case Poor = 'poor';
    case Damaged = 'damaged';
    case NotReturned = 'not_returned';

    public function label(): string
    {
        return match ($this) {
            self::Good => 'Good',
            self::Fair => 'Fair',
            self::Poor => 'Poor',
            self::Damaged => 'Damaged',
            self::NotReturned => 'Not Returned',
        };
    }
}
