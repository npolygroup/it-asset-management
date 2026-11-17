<?php

namespace App\Models;

use Spatie\Activitylog\Models\Activity;

/** Spatie activity record enriched with request context. */
class ActivityLog extends Activity
{
    protected static function booted(): void
    {
        static::creating(function (self $log) {
            if (! app()->runningInConsole() || app()->runningUnitTests()) {
                $request = request();
                $log->ip_address ??= $request->ip();
                $log->user_agent ??= mb_substr((string) $request->userAgent(), 0, 255);
            }
        });
    }
}
