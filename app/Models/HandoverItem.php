<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class HandoverItem extends Model
{
    use HasFactory;

    protected $fillable = [
        'line_no', 'device_category_id', 'device_id', 'description', 'model_name', 'serial_number',
        'quantity', 'condition', 'accessories', 'remarks',
    ];

    protected function casts(): array
    {
        return ['accessories' => 'array', 'quantity' => 'integer'];
    }

    public function handover(): BelongsTo
    {
        return $this->belongsTo(Handover::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(DeviceCategory::class, 'device_category_id');
    }

    public function device(): BelongsTo
    {
        return $this->belongsTo(Device::class);
    }

    public function assignment(): HasOne
    {
        return $this->hasOne(DeviceAssignment::class);
    }
}
