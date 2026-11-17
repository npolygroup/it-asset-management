<?php

namespace App\Models;

use App\Models\Concerns\BelongsToAccessScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** quantity_on_hand changes only through StockService, which writes a StockMovement for every change. */
class ItemStock extends Model
{
    use BelongsToAccessScope;

    protected $fillable = ['organization_id', 'unit_id', 'device_category_id', 'reorder_level'];

    protected function casts(): array
    {
        return ['quantity_on_hand' => 'integer', 'reorder_level' => 'integer'];
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(DeviceCategory::class, 'device_category_id');
    }

    public function movements(): HasMany
    {
        return $this->hasMany(StockMovement::class);
    }
}
