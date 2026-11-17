<?php

namespace App\Http\Controllers\Asset;

use App\Enums\AssetEvent;
use App\Http\Controllers\Controller;
use App\Models\AssetHistory;
use App\Models\Unit;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Centralised, read-only view of the asset lifecycle ledger across all devices in scope. */
class AssetHistoryController extends Controller
{
    public function index(Request $request): View
    {
        abort_unless($request->user()->can('history.view'), 403);

        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'event' => ['nullable', Rule::enum(AssetEvent::class)],
            'unit' => ['nullable', 'integer'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
        ]);

        $events = AssetHistory::query() // unit-scoped
            ->with(['device' => fn ($q) => $q->withTrashed(), 'employee', 'performer', 'unit'])
            ->when($filters['search'] ?? null, fn ($q, $t) => $q->where(fn ($w) => $w
                ->whereHas('device', fn ($d) => $d->withTrashed()->where(fn ($x) => $x->where('asset_code', 'like', "%{$t}%")->orWhere('serial_number', 'like', "%{$t}%")))
                ->orWhereHas('employee', fn ($e) => $e->where(fn ($x) => $x->where('employee_code', 'like', "{$t}%")->orWhere('name', 'like', "%{$t}%")))))
            ->when($filters['event'] ?? null, fn ($q, $e) => $q->where('event', $e))
            ->when($filters['unit'] ?? null, fn ($q, $u) => $q->where('unit_id', $u))
            ->when($filters['from'] ?? null, fn ($q, $d) => $q->whereDate('occurred_at', '>=', $d))
            ->when($filters['to'] ?? null, fn ($q, $d) => $q->whereDate('occurred_at', '<=', $d))
            ->latest('occurred_at')->latest('id')
            ->paginate($this->perPage($request, 50))
            ->withQueryString();

        return view('assets.history.index', [
            'events' => $events,
            'filters' => $filters,
            'eventOptions' => AssetEvent::options(),
            'units' => Unit::visibleTo($request->user())->orderBy('name')->pluck('name', 'id'),
        ]);
    }
}
