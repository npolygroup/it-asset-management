<?php

namespace App\Http\Controllers;

use App\Exports\ReportExport;
use App\Models\Department;
use App\Models\DeviceCategory;
use App\Models\Organization;
use App\Models\Unit;
use App\Reports\Report;
use App\Reports\ReportFilters;
use App\Reports\ReportRegistry;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\Response;

class ReportController extends Controller
{
    public function __construct(private readonly ReportRegistry $registry) {}

    public function index(): View
    {
        return view('reports.index', ['groups' => $this->registry->all()->groupBy(fn (Report $r) => $r->group())]);
    }

    public function show(Request $request, string $key): View
    {
        [$report, $filters] = $this->resolve($request, $key);

        return view('reports.show', [
            'report' => $report,
            'filters' => $filters,
            'rows' => $report->paginate($filters, $this->perPage($request, 20)),
            'summary' => $report->summary($filters),
            'options' => $this->filterOptions($request, $report),
        ]);
    }

    public function export(Request $request, string $key, string $format): Response
    {
        abort_unless($request->user()->can('report.export'), 403);
        abort_unless(in_array($format, ['xlsx', 'pdf'], true), 404);

        [$report, $filters] = $this->resolve($request, $key);
        $filename = $report->key().'-'.now()->format('Y-m-d-His').'.'.$format;

        // Exports leave the system: always audit them.
        activity('report')->causedBy($request->user())->event('report_exported')
            ->withProperties(['report' => $report->key(), 'format' => $format, 'filters' => $filters->toQuery()])
            ->log("Exported {$report->title()} ({$format})");

        if ($format === 'xlsx') {
            return Excel::download(new ReportExport($report, $filters), $filename);
        }

        return Pdf::setOption('isFontSubsettingEnabled', true) // embed only the glyphs used: ~880 KB → tens of KB
            ->loadView('reports.pdf', $this->printData($request, $report, $filters))
            ->setPaper('a4', count($report->columns()) > 6 ? 'landscape' : 'portrait')
            ->download($filename);
    }

    public function print(Request $request, string $key): View
    {
        [$report, $filters] = $this->resolve($request, $key);

        return view('reports.print', $this->printData($request, $report, $filters));
    }

    // ---------------------------------------------------------------------

    /** @return array{0: Report, 1: ReportFilters} */
    private function resolve(Request $request, string $key): array
    {
        abort_unless($request->user()->can('report.view'), 403);

        $report = $this->registry->find($key);
        abort_if($report === null, 404);

        return [$report, ReportFilters::fromRequest($request)->only($report->filters())];
    }

    private function printData(Request $request, Report $report, ReportFilters $filters): array
    {
        $total = $report->total($filters);

        return [
            'report' => $report,
            'filters' => $filters,
            'filterText' => $this->describeFilters($request, $report, $filters),
            'rows' => iterator_to_array($report->rows($filters, Report::PRINT_LIMIT), false),
            'total' => $total,
            'truncated' => $total > Report::PRINT_LIMIT,
            'summary' => $report->summary($filters),
            'generatedBy' => $request->user()->name,
        ];
    }

    private function filterOptions(Request $request, Report $report): array
    {
        $user = $request->user();
        $has = fn ($f) => in_array($f, $report->filters(), true);

        return [
            'organizations' => $has('organization') ? Organization::visibleTo($user)->orderBy('name')->pluck('name', 'id') : collect(),
            'units' => $has('unit') ? Unit::visibleTo($user)->orderBy('name')->pluck('name', 'id') : collect(),
            'departments' => $has('department') ? Department::orderBy('name')->pluck('name', 'id') : collect(),
            'categories' => $has('category') ? DeviceCategory::ordered()->pluck('name', 'id') : collect(),
            'statuses' => $has('status') ? $report->statusOptions() : [],
        ];
    }

    /** Human-readable filter line for printed/PDF output. */
    private function describeFilters(Request $request, Report $report, ReportFilters $f): string
    {
        $o = $this->filterOptions($request, $report);
        $parts = array_filter([
            $f->from || $f->to ? $report->dateLabel().': '.($f->from ?? '…').' to '.($f->to ?? '…') : null,
            $f->organizationId ? 'Organization: '.($o['organizations'][$f->organizationId] ?? '—') : null,
            $f->unitId ? 'Unit: '.($o['units'][$f->unitId] ?? '—') : null,
            $f->departmentId ? 'Department: '.($o['departments'][$f->departmentId] ?? '—') : null,
            $f->categoryId ? 'Category: '.($o['categories'][$f->categoryId] ?? '—') : null,
            $f->status ? 'Status: '.($o['statuses'][$f->status] ?? Str::headline($f->status)) : null,
            $f->employee ? 'Employee: '.$f->employee : null,
            $f->search ? 'Search: '.$f->search : null,
        ]);

        return $parts ? implode('; ', $parts) : 'No filters (everything you have access to)';
    }
}
