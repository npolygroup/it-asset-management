<?php

namespace App\Models;

use App\Enums\AssignmentStatus;
use App\Models\Concerns\BelongsToAccessScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One row per holding period. Never deleted. Created by HandoverService,
 * closed (returned_at / takeover_item_id) by TakeoverService.
 */
class DeviceAssignment extends Model
{
    use BelongsToAccessScope;

    protected $guarded = ['*']; // written only via forceFill() inside services

    protected function casts(): array
    {
        return [
            'assigned_at' => 'date',
            'returned_at' => 'date',
            'status' => AssignmentStatus::class,
        ];
    }

    public function device(): BelongsTo
    {
        return $this->belongsTo(Device::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(DeviceCategory::class, 'device_category_id');
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function handover(): BelongsTo
    {
        return $this->belongsTo(Handover::class);
    }

    public function handoverItem(): BelongsTo
    {
        return $this->belongsTo(HandoverItem::class);
    }

    public function takeoverItem(): BelongsTo
    {
        return $this->belongsTo(TakeoverItem::class);
    }

    public function accessories(): HasMany
    {
        return $this->hasMany(DeviceAssignmentAccessory::class);
    }
}
