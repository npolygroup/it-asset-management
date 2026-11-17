<?php

namespace App\Enums;

enum LoginEvent: string
{
    use Concerns\HasOptions;

    case Login = 'login';
    case Failed = 'failed';
    case LockedOut = 'locked_out';
    case Logout = 'logout';

    public function label(): string
    {
        return match ($this) {
            self::Login => 'Login',
            self::Failed => 'Failed',
            self::LockedOut => 'Locked Out',
            self::Logout => 'Logout',
        };
    }
}
