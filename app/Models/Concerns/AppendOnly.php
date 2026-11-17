<?php

namespace App\Models\Concerns;

use LogicException;

/**
 * Ledger tables (asset history, stock movements, login history) may only be inserted into.
 */
trait AppendOnly
{
    public static function bootAppendOnly(): void
    {
        static::updating(fn () => throw new LogicException(static::class.' records are append-only.'));
        static::deleting(fn () => throw new LogicException(static::class.' records are append-only.'));
    }
}
