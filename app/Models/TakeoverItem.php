<?php

namespace App\Models;

use App\Enums\DeviceStatus;
use App\Enums\ReturnCondition;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TakeoverItem extends Model
{
    protected $fillable = [
        'device_assignment_id', 'quantity_returned', 'return_condition', 'damage_details',
        'needs_repair', 'resulting_status', 'remarks',
    ];

    protected function casts(): array
    {
        return [
            'needs_repair' => 'boolean',
            'return_condition' => ReturnCondition::class,
            'resulting_status' => DeviceStatus::class,
        ];
    }

    public function takeover(): BelongsTo
    {
        return $this->belongsTo(Takeover::class);
    }

    public function assignment(): BelongsTo
    {
        return $this->belongsTo(DeviceAssignment::class, 'device_assignment_id');
    }

    public function device(): BelongsTo
    {
        return $this->belongsTo(Device::class);
    }
}
