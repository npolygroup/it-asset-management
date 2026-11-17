<?php

namespace App\Models;

use App\Models\Concerns\RecordsUserstamps;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class DeviceCategory extends Model
{
    use HasFactory, RecordsUserstamps, SoftDeletes;

    protected $fillable = ['code', 'name', 'is_serialized', 'has_specs', 'sort_order', 'is_active'];

    protected function casts(): array
    {
        return ['is_serialized' => 'boolean', 'has_specs' => 'boolean', 'is_active' => 'boolean'];
    }

    public function devices(): HasMany
    {
        return $this->hasMany(Device::class);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function scopeOrdered(Builder $query): Builder
    {
        return $query->orderBy('sort_order')->orderBy('name');
    }
}
