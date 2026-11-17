<?php

namespace App\Models;

use App\Enums\DeviceStatus;
use App\Enums\MaintenanceStatus;
use App\Models\Concerns\BelongsToAccessScope;
use App\Models\Concerns\RecordsUserstamps;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DeviceMaintenance extends Model
{
    use BelongsToAccessScope, RecordsUserstamps;

    protected $table = 'device_maintenance';

    protected $fillable = ['issue', 'supplier_id', 'sent_at', 'expected_return_at', 'cost', 'resolution'];

    protected function casts(): array
    {
        return [
            'sent_at' => 'date',
            'expected_return_at' => 'date',
            'completed_at' => 'date',
            'cost' => 'decimal:2',
            'status' => MaintenanceStatus::class,
            'status_before' => DeviceStatus::class,
        ];
    }

    public function device(): BelongsTo
    {
        return $this->belongsTo(Device::class);
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function takeoverItem(): BelongsTo
    {
        return $this->belongsTo(TakeoverItem::class);
    }
}
