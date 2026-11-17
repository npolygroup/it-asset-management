<?php

namespace App\Models;

use App\Models\Concerns\BelongsToAccessScope;
use App\Models\Concerns\RecordsUserstamps;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Department extends Model
{
    use BelongsToAccessScope, HasFactory, RecordsUserstamps, SoftDeletes;

    protected $fillable = ['organization_id', 'code', 'name', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function employees(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(Employee::class);
    }

    /** Departments are organization-wide. */
    public function accessScopeColumn(): string
    {
        return 'organization_id';
    }
}
