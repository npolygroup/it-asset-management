<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Spatie\Permission\Models\Role as SpatieRole;

class Role extends SpatieRole
{
    protected $fillable = ['name', 'guard_name', 'label', 'description', 'level'];

    protected function casts(): array
    {
        return ['level' => 'integer', 'is_system' => 'boolean'];
    }

    /** Roles the actor may grant: strictly below their own level (Super Admin may grant any). */
    public function scopeAssignableBy(Builder $query, User $actor): Builder
    {
        return $actor->isSuperAdmin() ? $query : $query->where('level', '<', $actor->roleLevel());
    }
}
