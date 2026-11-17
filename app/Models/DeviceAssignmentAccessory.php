<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DeviceAssignmentAccessory extends Model
{
    protected $fillable = ['device_accessory_id', 'quantity', 'remarks'];

    public function assignment(): BelongsTo
    {
        return $this->belongsTo(DeviceAssignment::class, 'device_assignment_id');
    }

    public function accessory(): BelongsTo
    {
        return $this->belongsTo(DeviceAccessory::class, 'device_accessory_id');
    }
}
