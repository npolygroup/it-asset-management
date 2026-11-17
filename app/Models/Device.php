<?php

namespace App\Models;

use App\Enums\AssignmentStatus;
use App\Enums\DeviceCondition;
use App\Enums\DeviceStatus;
use App\Models\Concerns\BelongsToAccessScope;
use App\Models\Concerns\RecordsUserstamps;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Device extends Model
{
    use BelongsToAccessScope, HasFactory, RecordsUserstamps, SoftDeletes;

    /**
     * asset_code, status and current_employee_id are deliberately NOT fillable:
     * they change only through DeviceService / HandoverService / TakeoverService.
     */
    protected $fillable = [
        'asset_tag', 'name', 'device_category_id', 'brand_id', 'model', 'serial_number', 'processor', 'ram',
        'storage', 'operating_system', 'mac_address', 'purchase_date', 'purchase_price', 'invoice_no',
        'warranty_start', 'warranty_end', 'supplier_id', 'organization_id', 'unit_id', 'department_id',
        'location', 'condition', 'remarks',
    ];

    protected function casts(): array
    {
        return [
            'purchase_date' => 'date',
            'warranty_start' => 'date',
            'warranty_end' => 'date',
            'purchase_price' => 'decimal:2',
            'condition' => DeviceCondition::class,
            'status' => DeviceStatus::class,
        ];
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(DeviceCategory::class, 'device_category_id');
    }

    public function brand(): BelongsTo
    {
        return $this->belongsTo(Brand::class);
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function currentEmployee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'current_employee_id');
    }

    public function assignments(): HasMany
    {
        return $this->hasMany(DeviceAssignment::class);
    }

    public function activeAssignment(): HasOne
    {
        return $this->hasOne(DeviceAssignment::class)->where('status', AssignmentStatus::Active);
    }

    public function latestAssignment(): HasOne
    {
        return $this->hasOne(DeviceAssignment::class)->latestOfMany('id');
    }

    public function histories(): HasMany
    {
        return $this->hasMany(AssetHistory::class);
    }

    public function maintenances(): HasMany
    {
        return $this->hasMany(DeviceMaintenance::class);
    }

    public function attachments(): MorphMany
    {
        return $this->morphMany(Attachment::class, 'attachable');
    }

    /** Any transaction history means the device may never be deleted, only retired/disposed. */
    public function hasTransactionHistory(): bool
    {
        return $this->assignments()->exists()
            || HandoverItem::where('device_id', $this->getKey())->exists()
            || $this->maintenances()->exists();
    }
}
