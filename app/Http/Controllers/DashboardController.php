<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\Department;
use App\Models\Organization;
use App\Models\Unit;
use App\Models\User;
use App\Reports\ReportFilters;
use App\Services\Reporting\DashboardService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\View\View;

/** Every figure goes through the user's access scope; filters only narrow it further. */
class DashboardController extends Controller
{
    public function __invoke(Request $request, DashboardService $dashboard): View
    {
        $user = $request->user();
        $filters = ReportFilters::fromRequest($request)->only(['date', 'organization', 'unit', 'department']);
        $scope = $user->accessScope();
        $units = Unit::visibleTo($user);

        return view('dashboard', array_merge($dashboard->build($user, $filters), [
            'user' => $user,
            'filters' => $filters,
            'options' => [
                'organizations' => Organization::visibleTo($user)->orderBy('name')->pluck('name', 'id'),
                'units' => (clone $units)->orderBy('name')->pluck('name', 'id'),
                'departments' => Department::where('is_active', true)->orderBy('name')->pluck('name', 'id'),
            ],
            'scopeLabel' => $scope->isUnrestricted()
                ? 'all organizations'
                : $units->count().' '.\Illuminate\Support\Str::plural('unit', $units->count()),
            'activity' => $this->recentActivity($user),
            'actions' => $this->quickActions($user),
        ]));
    }

    private function recentActivity(User $user)
    {
        return ActivityLog::query()
            ->with('causer')
            ->when(! $user->can('activity-log.view'),
                // Without audit rights, users only see their own actions.
                fn ($q) => $q->where('causer_type', $user->getMorphClass())->where('causer_id', $user->id))
            ->when($user->can('activity-log.view') && ! $user->accessScope()->isUnrestricted(),
                fn ($q) => $q->where('causer_type', $user->getMorphClass())->whereIn('causer_id', User::visibleTo($user)->select('id')))
            ->latest('id')
            ->limit(7)
            ->get();
    }

    /**
     * Shortcuts the user can actually use. Each opens the matching modal: list pages
     * accept ?open=create; the employee modal is global, so it opens in place.
     *
     * @return list<array{0: string, 1: string, 2: string, 3: ?string}> label, url, icon, Alpine click
     */
    private function quickActions(User $user): array
    {
        $candidates = [
            ['Record handover', 'handovers.index', 'handover.create', 'arrow-up', null],
            ['Record takeover', 'takeovers.index', 'takeover.create', 'arrow-down', null],
            ['Register device', 'devices.index', 'device.create', 'cpu', null],
            ['Add employee', 'employees.create', 'employee.create', 'user-plus', "\$dispatch('open-employee-modal', { mode: 'create' })"],
        ];

        return array_values(array_map(
            fn ($a) => [$a[0], $a[4] ? route($a[1]) : route($a[1], ['open' => 'create']), $a[3], $a[4]],
            array_filter($candidates, fn ($a) => Route::has($a[1]) && $user->can($a[2])),
        ));
    }
}
