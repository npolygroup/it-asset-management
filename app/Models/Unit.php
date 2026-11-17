<?php

namespace App\Models;

use App\Enums\UnitType;
use App\Models\Concerns\RecordsUserstamps;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Unit extends Model
{
    use HasFactory, RecordsUserstamps, SoftDeletes;

    protected $fillable = ['organization_id', 'code', 'name', 'type', 'address', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'type' => UnitType::class];
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'user_unit_access');
    }

    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        $scope = $user->accessScope();

        return $scope->isUnrestricted() ? $query : $query->whereIn('units.id', $scope->unitIds());
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('units.is_active', true);
    }
}
