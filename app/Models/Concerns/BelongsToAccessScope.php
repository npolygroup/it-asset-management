<?php

namespace App\Models\Concerns;

use App\Models\Organization;
use App\Models\Scopes\ScopedToUserAccess;
use App\Models\Unit;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * For models owned by an organization/unit. Adds the access global scope.
 * Override accessScopeColumn() to scope by organization_id instead of unit_id.
 */
trait BelongsToAccessScope
{
    public static function bootBelongsToAccessScope(): void
    {
        static::addGlobalScope(new ScopedToUserAccess);
    }

    public function accessScopeColumn(): string
    {
        return 'unit_id';
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }
}
