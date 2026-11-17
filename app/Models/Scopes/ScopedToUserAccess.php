<?php

namespace App\Models\Scopes;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;
use Illuminate\Support\Facades\Auth;

/**
 * Restricts every query on a tenant-owned model to the authenticated user's
 * units/organizations. Because it also applies to route-model binding, a
 * record ID from another unit resolves to 404 (no IDOR).
 *
 * - Authenticated web user  → filtered by AccessScope
 * - Unauthenticated HTTP    → no rows (default deny)
 * - Console (seeders, jobs) → unfiltered
 */
class ScopedToUserAccess implements Scope
{
    public function apply(Builder $builder, Model $model): void
    {
        /** @var \App\Models\User|null $user */
        $user = Auth::user();

        if ($user === null) {
            if (! app()->runningInConsole()) {
                $builder->whereRaw('1 = 0');
            }

            return;
        }

        $scope = $user->accessScope();

        if ($scope->isUnrestricted()) {
            return;
        }

        $column = $model->accessScopeColumn();
        $ids = $column === 'organization_id' ? $scope->organizationIds() : $scope->unitIds();

        $builder->whereIn($model->qualifyColumn($column), $ids);
    }
}
