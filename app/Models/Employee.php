<?php

namespace App\Models;

use App\Enums\AssignmentStatus;
use App\Enums\EmployeeStatus;
use App\Models\Concerns\BelongsToAccessScope;
use App\Models\Concerns\RecordsUserstamps;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class Employee extends Model
{
    use BelongsToAccessScope, HasFactory, RecordsUserstamps, SoftDeletes;

    protected $fillable = [
        'employee_code', 'name', 'designation', 'organization_id', 'unit_id', 'department_id',
        'reporting_manager_id', 'email', 'mobile', 'pabx', 'floor', 'working_zone', 'ip_address',
        'joining_date', 'end_date',
    ];

    protected function casts(): array
    {
        return [
            'joining_date' => 'date',
            'end_date' => 'date',
            'api_synced_at' => 'datetime',
            'status' => EmployeeStatus::class,
        ];
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function reportingManager(): BelongsTo
    {
        return $this->belongsTo(self::class, 'reporting_manager_id');
    }

    public function user(): HasOne
    {
        return $this->hasOne(User::class);
    }

    public function transfers(): HasMany
    {
        return $this->hasMany(EmployeeTransfer::class);
    }

    public function assignments(): HasMany
    {
        return $this->hasMany(DeviceAssignment::class);
    }

    public function activeAssignments(): HasMany
    {
        return $this->assignments()->where('status', AssignmentStatus::Active);
    }

    public function handovers(): HasMany
    {
        return $this->hasMany(Handover::class);
    }

    public function takeovers(): HasMany
    {
        return $this->hasMany(Takeover::class);
    }
}
