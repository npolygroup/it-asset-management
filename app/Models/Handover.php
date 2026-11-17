<?php

namespace App\Models;

use App\Enums\TransactionStatus;
use App\Models\Concerns\BelongsToAccessScope;
use App\Models\Concerns\RecordsUserstamps;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;

class Handover extends Model
{
    use BelongsToAccessScope, HasFactory, RecordsUserstamps;

    /** reference_no, status, employee and ownership columns are set by HandoverService only. */
    protected $fillable = ['handover_date', 'remarks'];

    protected function casts(): array
    {
        return [
            'employee_snapshot' => 'array',
            'handover_date' => 'date',
            'completed_at' => 'datetime',
            'acknowledged_at' => 'datetime',
            'cancelled_at' => 'datetime',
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
        return $this->hasMany(HandoverItem::class)->orderBy('line_no');
    }

    public function assignments(): HasMany
    {
        return $this->hasMany(DeviceAssignment::class);
    }

    public function handedOverBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'handed_over_by');
    }

    public function attachments(): MorphMany
    {
        return $this->morphMany(Attachment::class, 'attachable');
    }
}
