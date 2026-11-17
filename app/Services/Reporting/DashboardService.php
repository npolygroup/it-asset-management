<?php

namespace App\Services\Reporting;

use App\Enums\DeviceCondition;
use App\Enums\DeviceStatus;
use App\Enums\EmployeeStatus;
use App\Enums\TransactionStatus;
use App\Models\Device;
use App\Models\Employee;
use App\Models\Handover;
use App\Models\Organization;
use App\Models\Takeover;
use App\Models\Unit;
use App\Models\User;
use App\Reports\ReportFilters;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

/**
 * Dashboard figures. Every query starts from a scoped model, so Super Admins
 * see consolidated numbers and unit users see only their units. Filters only
 * narrow further.
 */
class DashboardService
{
    public function build(User $user, ReportFilters $f): array
    {
        $devices = fn (): Builder => $f->applyPlacement(Device::query(), 'devices');

        $statusCounts = $devices()->selectRaw('status, COUNT(*) as total')->groupBy('status')->pluck('total', 'status');
        $fleet = collect(DeviceStatus::cases())->map(fn (DeviceStatus $s) => ['status' => $s, 'count' => (int) ($statusCounts[$s->value] ?? 0)]);

        [$start, $end] = $this->period($f);

        // `condition` is a reserved word in MySQL/MariaDB, so it must be quoted.
        $conditionCounts = $devices()->selectRaw('`devices`.`condition` as cond, COUNT(*) as total')
            ->groupBy('cond')->pluck('total', 'cond');

        return [
            'fleet' => $fleet,
            'fleetTotal' => $fleet->sum('count'),
            'kpis' => [
                'employees' => $f->applyPlacement(Employee::query(), 'employees')->where('status', EmployeeStatus::Active)->count(),
                'handovers_today' => $f->applyPlacement(Handover::query(), 'handovers')
                    ->where('status', TransactionStatus::Completed)->whereDate('handover_date', today())->count(),
                'takeovers_today' => $f->applyPlacement(Takeover::query(), 'takeovers')->whereDate('takeover_date', today())->count(),
                'warranty' => $devices()->whereBetween('warranty_end', [today()->toDateString(), today()->addDays(60)->toDateString()])->count(),
                'units' => Unit::visibleTo($user)->when($f->organizationId, fn ($q, $id) => $q->where('organization_id', $id))->count(),
                'organizations' => Organization::visibleTo($user)->count(),
            ],
            'monthly' => $this->monthly($f, $start, $end),
            'period' => [$start, $end],
            'byCategory' => $this->topN(
                $devices()->join('device_categories', 'device_categories.id', '=', 'devices.device_category_id')
                    ->selectRaw('device_categories.name as label, COUNT(*) as value')
                    ->groupBy('device_categories.name')->orderByDesc('value')->get(),
                7,
            ),
            'byPlacement' => $this->byPlacement($user, $f, $devices),
            'breakdown' => $this->breakdown($user, $f, $devices),
            'byCondition' => collect(DeviceCondition::cases())->map(fn (DeviceCondition $c) => [
                'label' => $c->label(),
                'value' => (int) ($conditionCounts[$c->value] ?? 0),
            ])->all(),
        ];
    }

    /** Monthly range: the filter dates if given (max 24 months), else the last 12 months. @return array{0: Carbon, 1: Carbon} */
    private function period(ReportFilters $f): array
    {
        $end = $f->to ? Carbon::parse($f->to)->endOfMonth() : now()->endOfMonth();
        $start = $f->from ? Carbon::parse($f->from)->startOfMonth() : $end->copy()->subMonths(11)->startOfMonth();

        if ($start->diffInMonths($end) > 23) {
            $start = $end->copy()->subMonths(23)->startOfMonth();
        }

        return [$start, $end];
    }

    /** Completed handovers and takeovers per month (documents, not items). */
    private function monthly(ReportFilters $f, Carbon $start, Carbon $end): array
    {
        $count = function (Builder $q, string $column) use ($start, $end) {
            return $q->whereBetween($column, [$start->toDateString(), $end->toDateString()])
                ->selectRaw("DATE_FORMAT({$column}, '%Y-%m') as ym, COUNT(*) as total")
                ->groupBy('ym')->pluck('total', 'ym');
        };

        $handovers = $count($f->applyPlacement(Handover::query(), 'handovers')->where('status', TransactionStatus::Completed), 'handover_date');
        $takeovers = $count($f->applyPlacement(Takeover::query(), 'takeovers'), 'takeover_date');

        $months = [];
        for ($m = $start->copy(); $m->lte($end); $m->addMonth()) {
            $key = $m->format('Y-m');
            $months[] = [
                'key' => $key,
                'label' => $m->format('M'),
                'long' => $m->format('F Y'),
                'handovers' => (int) ($handovers[$key] ?? 0),
                'takeovers' => (int) ($takeovers[$key] ?? 0),
            ];
        }

        return $months;
    }

    /** Organizations when the user sees several (and hasn't filtered to one); otherwise units. */
    private function byPlacement(User $user, ReportFilters $f, callable $devices): array
    {
        $byOrg = ! $f->organizationId && ! $f->unitId && Organization::visibleTo($user)->count() > 1;
        [$table, $key] = $byOrg ? ['organizations', 'organization_id'] : ['units', 'unit_id'];

        $rows = $devices()->join($table, "{$table}.id", '=', "devices.{$key}")
            ->selectRaw("{$table}.name as label, COUNT(*) as value, SUM(CASE WHEN devices.status = 'assigned' THEN 1 ELSE 0 END) as assigned")
            ->groupBy("{$table}.name")->orderByDesc('value')->get();

        return [
            'title' => $byOrg ? 'Assets by organization' : 'Assets by unit',
            'rows' => $this->topN($rows, 8),
        ];
    }

    /**
     * Per-organization (or per-unit) rows for the dashboard summary cards:
     * device status split plus today's completed handovers and takeovers.
     *
     * @return array{label: string, rows: list<array<string, int|string>>}
     */
    private function breakdown(User $user, ReportFilters $f, callable $devices): array
    {
        $byOrg = ! $f->organizationId && ! $f->unitId && Organization::visibleTo($user)->count() > 1;
        [$table, $key] = $byOrg ? ['organizations', 'organization_id'] : ['units', 'unit_id'];
        $name = $byOrg ? "COALESCE(NULLIF({$table}.short_name, ''), {$table}.name)" : "{$table}.name";

        $status = $devices()->join($table, "{$table}.id", '=', "devices.{$key}")
            ->selectRaw("{$name} as label, COUNT(*) as total,
                SUM(CASE WHEN devices.status = 'assigned' THEN 1 ELSE 0 END) as assigned,
                SUM(CASE WHEN devices.status = 'available' THEN 1 ELSE 0 END) as available,
                SUM(CASE WHEN devices.status IN ('under_maintenance', 'damaged', 'lost') THEN 1 ELSE 0 END) as attention")
            ->groupBy('label')->orderByDesc('total')->get()->keyBy('label');

        $today = fn (Builder $q, string $prefix, string $column) => $q
            ->join($table, "{$table}.id", '=', "{$prefix}.{$key}")
            ->whereDate("{$prefix}.{$column}", today())
            ->selectRaw("{$name} as label, COUNT(*) as total")->groupBy('label')->pluck('total', 'label');

        $handovers = $today($f->applyPlacement(Handover::query(), 'handovers')->where('handovers.status', TransactionStatus::Completed), 'handovers', 'handover_date');
        $takeovers = $today($f->applyPlacement(Takeover::query(), 'takeovers'), 'takeovers', 'takeover_date');

        $labels = $status->keys()->merge($handovers->keys())->merge($takeovers->keys())->unique();

        return [
            'label' => $byOrg ? 'Organization' : 'Unit',
            'rows' => $labels->map(fn ($label) => [
                'label' => (string) $label,
                'total' => (int) ($status[$label]->total ?? 0),
                'assigned' => (int) ($status[$label]->assigned ?? 0),
                'available' => (int) ($status[$label]->available ?? 0),
                'attention' => (int) ($status[$label]->attention ?? 0),
                'handovers' => (int) ($handovers[$label] ?? 0),
                'takeovers' => (int) ($takeovers[$label] ?? 0),
            ])->values()->all(),
        ];
    }

    /** Keep the top $n rows and fold the rest into "Other" (never invent extra colors). */
    private function topN($rows, int $n): array
    {
        $rows = collect($rows)->map(fn ($r) => ['label' => $r->label ?? $r['label'], 'value' => (int) ($r->value ?? $r['value'])]);

        if ($rows->count() <= $n + 1) {
            return $rows->values()->all();
        }

        return $rows->take($n)->push(['label' => 'Other', 'value' => $rows->slice($n)->sum('value')])->values()->all();
    }
}
