<?php

namespace App\Reports\Definitions;

use App\Enums\TransactionStatus;
use App\Models\HandoverItem;
use App\Reports\Report;
use App\Reports\ReportFilters;
use Illuminate\Database\Eloquent\Builder;

/** One row per item handed over in completed handovers. */
class HandoverReport extends Report
{
    public function key(): string
    {
        return 'handovers';
    }

    public function title(): string
    {
        return 'Handover report';
    }

    public function description(): string
    {
        return 'Every item issued through completed handovers in the period.';
    }

    public function group(): string
    {
        return 'Transactions';
    }

    public function filters(): array
    {
        return ['date', 'organization', 'unit', 'department', 'category', 'employee', 'search'];
    }

    public function dateLabel(): string
    {
        return 'Handover date';
    }

    public function columns(): array
    {
        return [
            'reference' => 'Reference', 'date' => 'Date', 'employee_code' => 'Employee ID', 'employee' => 'Employee',
            'unit' => 'Unit', 'item' => 'Item', 'description' => 'Description', 'asset_code' => 'Asset ID',
            'serial' => 'Serial number', 'quantity' => 'Qty', 'by' => 'Handed over by',
        ];
    }

    public function numericColumns(): array
    {
        return ['quantity'];
    }

    protected function query(ReportFilters $f): Builder
    {
        // HandoverItem is not scoped itself: every row is constrained through its (scoped) handover.
        return HandoverItem::query()
            ->join('handovers', 'handovers.id', '=', 'handover_items.handover_id')
            ->whereHas('handover', function ($h) use ($f) {
                $h->where('status', TransactionStatus::Completed);
                $f->applyPlacement($h, 'handovers');
                $f->applyDates($h, 'handovers.handover_date');
                $f->applyEmployee($h);
                $h->when($f->search, fn ($q, $t) => $q->where('reference_no', 'like', "%{$t}%"));
            })
            ->when($f->categoryId, fn ($q, $id) => $q->where('handover_items.device_category_id', $id))
            ->with(['handover.employee', 'handover.unit', 'handover.handedOverBy', 'category', 'device'])
            ->select('handover_items.*')
            ->orderByDesc('handovers.handover_date')->orderBy('handovers.id')->orderBy('handover_items.line_no');
    }

    protected function map(mixed $i): array
    {
        $h = $i->handover;

        return [
            'reference' => $h->reference_no,
            'date' => $h->handover_date->format('d M Y'),
            'employee_code' => $h->employee->employee_code,
            'employee' => $h->employee->name,
            'unit' => $h->unit->name,
            'item' => $i->category->name,
            'description' => $i->description ?: $i->device?->name,
            'asset_code' => $i->device?->asset_code,
            'serial' => $i->serial_number,
            'quantity' => $i->quantity,
            'by' => $h->handedOverBy->name,
        ];
    }

    public function summary(ReportFilters $f): array
    {
        $q = $this->query($f)->reorder();

        return [
            'Handovers' => number_format((clone $q)->distinct()->count('handover_items.handover_id')),
            'Items issued' => number_format((int) (clone $q)->sum('handover_items.quantity')),
        ];
    }
}
