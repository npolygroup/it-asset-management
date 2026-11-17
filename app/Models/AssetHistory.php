<?php

namespace App\Models;

use App\Enums\AssetEvent;
use App\Enums\DeviceStatus;
use App\Models\Concerns\AppendOnly;
use App\Models\Concerns\BelongsToAccessScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/** Immutable lifecycle ledger. Written only by AssetHistoryRecorder. */
class AssetHistory extends Model
{
    use AppendOnly, BelongsToAccessScope;

    public $timestamps = false;

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'event' => AssetEvent::class,
            'from_status' => DeviceStatus::class,
            'to_status' => DeviceStatus::class,
            'meta' => 'array',
            'occurred_at' => 'datetime',
        ];
    }

    public function device(): BelongsTo
    {
        return $this->belongsTo(Device::class);
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function reference(): MorphTo
    {
        return $this->morphTo();
    }

    public function performer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'performed_by');
    }
}
