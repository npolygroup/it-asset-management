<?php

namespace App\Reports\Definitions;

use App\Enums\AssetEvent;
use App\Models\AssetHistory;
use App\Reports\Report;
use App\Reports\ReportFilters;
use Illuminate\Database\Eloquent\Builder;

class AssetHistoryReport extends Report
{
    public function key(): string
    {
        return 'asset-history';
    }

    public function title(): string
    {
        return 'Asset history report';
    }

    public function description(): string
    {
        return 'The lifecycle ledger: registrations, handovers, takeovers, repairs and status changes.';
    }

    public function group(): string
    {
        return 'Transactions';
    }

    public function filters(): array
    {
        return ['date', 'organization', 'unit', 'status', 'employee', 'search'];
    }

    public function dateLabel(): string
    {
        return 'Event date';
    }

    /** The status filter selects the event type here. */
    public function statusOptions(): array
    {
        return AssetEvent::options();
    }

    public function columns(): array
    {
        return [
            'when' => 'When', 'asset_code' => 'Asset ID', 'device' => 'Device', 'event' => 'Event', 'details' => 'Details',
            'change' => 'Status change', 'employee' => 'Employee', 'unit' => 'Unit', 'by' => 'Recorded by',
        ];
    }

    protected function query(ReportFilters $f): Builder
    {
        $q = AssetHistory::query()
            ->with(['device' => fn ($d) => $d->withTrashed(), 'employee', 'unit', 'performer']);

        $f->applyPlacement($q, 'asset_histories');
        $f->applyDates($q, 'asset_histories.occurred_at');

        return $q
            ->when($f->status && AssetEvent::tryFrom($f->status), fn ($q) => $q->where('event', $f->status))
            ->when($f->employee, fn ($q) => $f->applyEmployee($q))
            ->when($f->search, fn ($q, $t) => $q->whereHas('device', fn ($d) => $d->withTrashed()
                ->where(fn ($w) => $w->where('asset_code', 'like', "%{$t}%")->orWhere('serial_number', 'like', "%{$t}%"))))
            ->orderByDesc('occurred_at')->orderByDesc('id');
    }

    protected function map(mixed $h): array
    {
        return [
            'when' => $h->occurred_at->format('d M Y H:i'),
            'asset_code' => $h->device?->asset_code,
            'device' => $h->device?->name,
            'event' => $h->event->label(),
            'details' => $h->description,
            'change' => $h->from_status && $h->to_status ? $h->from_status->label().' to '.$h->to_status->label() : null,
            'employee' => $h->employee?->name,
            'unit' => $h->unit->name,
            'by' => $h->performer?->name ?? 'System',
        ];
    }
}
