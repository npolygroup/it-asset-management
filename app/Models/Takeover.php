<?php

namespace App\Models;

use App\Enums\TakeoverReason;
use App\Enums\TransactionStatus;
use App\Models\Concerns\BelongsToAccessScope;
use App\Models\Concerns\RecordsUserstamps;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;

class Takeover extends Model
{
    use BelongsToAccessScope, RecordsUserstamps;

    protected $fillable = ['takeover_date', 'reason', 'remarks'];

    protected function casts(): array
    {
        return [
            'employee_snapshot' => 'array',
            'takeover_date' => 'date',
            'completed_at' => 'datetime',
            'acknowledged_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'reason' => TakeoverReason::class,
            'status' => TransactionStatus::class,
        ];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(TakeoverItem::class);
    }

    public function takenOverBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'taken_over_by');
    }

    public function attachments(): MorphMany
    {
        return $this->morphMany(Attachment::class, 'attachable');
    }
}
