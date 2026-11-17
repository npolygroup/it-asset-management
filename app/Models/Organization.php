<?php

namespace App\Models;

use App\Models\Concerns\RecordsUserstamps;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Organization extends Model
{
    use HasFactory, RecordsUserstamps, SoftDeletes;

    protected $fillable = ['code', 'name', 'short_name', 'address', 'phone', 'email', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function logoUrl(): ?string
    {
        return $this->logo_path ? \Illuminate\Support\Facades\Storage::disk('public')->url($this->logo_path) : null;
    }

    public function units(): HasMany
    {
        return $this->hasMany(Unit::class);
    }

    public function departments(): HasMany
    {
        return $this->hasMany(Department::class);
    }

    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class);
    }

    /** Organizations are master data, filtered explicitly (not via global scope) so auth/seeding can always read them. */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        $scope = $user->accessScope();

        return $scope->isUnrestricted() ? $query : $query->whereIn('id', $scope->organizationIds());
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }
}
