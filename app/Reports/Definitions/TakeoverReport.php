<?php

namespace App\Reports\Definitions;

use App\Enums\TakeoverReason;
use App\Models\TakeoverItem;
use App\Reports\Report;
use App\Reports\ReportFilters;
use Illuminate\Database\Eloquent\Builder;

/** One row per item returned (or reported missing) in takeovers. */
class TakeoverReport extends Report
{
    public function key(): string
    {
        return 'takeovers';
    }

    public function title(): string
    {
        return 'Takeover report';
    }

    public function description(): string
    {
        return 'Items returned by employees, their condition, what happened next and any missing accessories.';
    }

    public function group(): string
    {
        return 'Transactions';
    }

    public function filters(): array
    {
        return ['date', 'organization', 'unit', 'department', 'employee', 'status', 'search'];
    }

    public function dateLabel(): string
    {
        return 'Takeover date';
    }

    /** The status filter selects the takeover reason here. */
    public function statusOptions(): array
    {
        return TakeoverReason::options();
    }

    public function columns(): array
    {
        return [
            'reference' => 'Reference', 'date' => 'Date', 'reason' => 'Reason', 'employee_code' => 'Employee ID',
            'employee' => 'Employee', 'item' => 'Item', 'asset_code' => 'Asset ID', 'issued' => 'Issued',
            'returned' => 'Returned', 'condition' => 'Condition', 'result' => 'Result', 'missing' => 'Missing accessories',
            'notes' => 'Damage / remarks',
        ];
    }

    public function numericColumns(): array
    {
        return ['issued', 'returned'];
    }

    protected function query(ReportFilters $f): Builder
    {
        return TakeoverItem::query()
            ->join('takeovers', 'takeovers.id', '=', 'takeover_items.takeover_id')
            ->whereHas('takeover', function ($t) use ($f) {
                $f->applyPlacement($t, 'takeovers');
                $f->applyDates($t, 'takeovers.takeover_date');
                $f->applyEmployee($t);
                $t->when($f->status && TakeoverReason::tryFrom($f->status), fn ($q) => $q->where('reason', $f->status));
                $t->when($f->search, fn ($q, $s) => $q->where('reference_no', 'like', "%{$s}%"));
            })
            ->with(['takeover.employee', 'assignment.category', 'assignment.accessories.accessory', 'device'])
            ->select('takeover_items.*')
            ->orderByDesc('takeovers.takeover_date')->orderBy('takeovers.id')->orderBy('takeover_items.id');
    }

    protected function map(mixed $i): array
    {
        $t = $i->takeover;
        $a = $i->assignment;
        $missing = $a->accessories->where('missing_quantity', '>', 0)
            ->map(fn ($m) => $m->accessory->name.' x'.$m->missing_quantity)->implode(', ');

        return [
            'reference' => $t->reference_no,
            'date' => $t->takeover_date->format('d M Y'),
            'reason' => $t->reason->label(),
            'employee_code' => $t->employee->employee_code,
            'employee' => $t->employee->name,
            'item' => $i->device?->name ?? $a->category->name,
            'asset_code' => $i->device?->asset_code,
            'issued' => $a->quantity,
            'returned' => $i->quantity_returned,
            'condition' => $i->return_condition->label(),
            'result' => $i->resulting_status?->label() ?? (in_array($i->return_condition->value, ['good', 'fair']) ? 'Back to stock' : 'Written off'),
            'missing' => $missing ?: null,
            'notes' => $i->damage_details ?: $i->remarks,
        ];
    }
}
