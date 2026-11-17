<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ActivityLogController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $request->validate([
            'log' => ['nullable', 'string', 'max:50'],
            'search' => ['nullable', 'string', 'max:100'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
        ]);

        $actor = $request->user();

        $logs = ActivityLog::query()
            ->with('causer')
            // Non super admins only see actions performed by users inside their scope.
            ->when(! $actor->accessScope()->isUnrestricted(), fn ($q) => $q
                ->where('causer_type', (new User)->getMorphClass())
                ->whereIn('causer_id', User::visibleTo($actor)->select('id')))
            ->when($filters['log'] ?? null, fn ($q, $log) => $q->where('log_name', $log))
            ->when($filters['search'] ?? null, fn ($q, $term) => $q->where('description', 'like', "%{$term}%"))
            ->when($filters['from'] ?? null, fn ($q, $from) => $q->whereDate('created_at', '>=', $from))
            ->when($filters['to'] ?? null, fn ($q, $to) => $q->whereDate('created_at', '<=', $to))
            ->latest('id')
            ->paginate($this->perPage($request))
            ->withQueryString();

        return view('admin.activity-logs.index', [
            'logs' => $logs,
            'filters' => $filters,
            'logNames' => ActivityLog::query()->distinct()->orderBy('log_name')->pluck('log_name'),
        ]);
    }
}
