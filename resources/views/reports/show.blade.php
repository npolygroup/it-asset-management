@php
    $has = fn ($f) => in_array($f, $report->filters(), true);
    $query = $filters->toQuery();
    $numeric = $report->numericColumns();
    $fmt = fn ($v, $col) => $v === null || $v === '' ? '—' : (in_array($col, $numeric, true) && is_numeric($v)
        ? (is_float($v) ? number_format($v, 2) : number_format($v)) : $v);
@endphp
<x-layouts.app :title="$report->title()" :breadcrumbs="['Reports' => route('reports.index'), $report->title() => null]">
    <x-ui.page-header :title="$report->title()" :description="$report->description()">
        <x-ui.button variant="secondary" icon="copy" :href="route('reports.print', ['key' => $report->key()] + $query)" target="_blank">Print</x-ui.button>
        @can('report.export')
            <x-ui.button variant="secondary" icon="arrow-down" :href="route('reports.export', ['key' => $report->key(), 'format' => 'pdf'] + $query)">PDF</x-ui.button>
            <x-ui.button icon="arrow-down" :href="route('reports.export', ['key' => $report->key(), 'format' => 'xlsx'] + $query)">Excel</x-ui.button>
        @endcan
    </x-ui.page-header>

    {{-- Filters: one row above the results --}}
    <form method="GET" class="mb-5 rounded-lg border border-slate-200/80 bg-white p-4">
        <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4 xl:grid-cols-6">
            @if ($has('date'))
                <div>
                    <label for="r_from" class="form-label">{{ $report->dateLabel() }} from</label>
                    <input id="r_from" type="date" name="from" value="{{ $filters->from }}" class="form-control">
                </div>
                <div>
                    <label for="r_to" class="form-label">to</label>
                    <input id="r_to" type="date" name="to" value="{{ $filters->to }}" class="form-control">
                </div>
            @endif
            @if ($has('organization') && $options['organizations']->count() > 1)
                <x-ui.select name="organization_id" label="Organization" :options="$options['organizations']" :selected="$filters->organizationId" placeholder="All" />
            @endif
            @if ($has('unit'))
                <x-ui.select name="unit_id" label="Unit" :options="$options['units']" :selected="$filters->unitId" placeholder="All" />
            @endif
            @if ($has('department'))
                <x-ui.select name="department_id" label="Department" :options="$options['departments']" :selected="$filters->departmentId" placeholder="All" />
            @endif
            @if ($has('category'))
                <x-ui.select name="category_id" label="Category" :options="$options['categories']" :selected="$filters->categoryId" placeholder="All" />
            @endif
            @if ($has('status') && $options['statuses'])
                <x-ui.select name="status" :label="$report->key() === 'takeovers' ? 'Reason' : ($report->key() === 'asset-history' ? 'Event' : ($report->key() === 'resignation-clearance' ? 'Clearance' : 'Status'))"
                             :options="$options['statuses']" :selected="$filters->status" placeholder="All" />
            @endif
            @if ($has('employee'))
                <x-ui.input name="employee" label="Employee ID or name" :value="$filters->employee" maxlength="100" />
            @endif
            @if ($has('search'))
                <x-ui.input name="search" label="Search" :value="$filters->search" maxlength="100" placeholder="Asset ID, serial, reference" />
            @endif
        </div>
        <div class="mt-4 flex items-center justify-between gap-3 border-t border-slate-100 pt-3">
            <p class="text-xs text-slate-500">
                @if ($report->key() === 'warranty-expiry' && ! $filters->from && ! $filters->to)Showing warranties ending in the next 90 days. @endif
                {{ number_format($rows->total()) }} {{ Str::plural('row', $rows->total()) }}
            </p>
            <div class="flex gap-2">
                @unless ($filters->isEmpty())<x-ui.button variant="ghost" :href="route('reports.show', $report->key())">Reset</x-ui.button>@endunless
                <x-ui.button type="submit" variant="secondary" icon="filter">Apply filters</x-ui.button>
            </div>
        </div>
    </form>

    @if ($summary)
        <div class="mb-5 flex flex-wrap gap-x-10 gap-y-3 rounded-lg bg-ink-900 px-6 py-4 text-white">
            @foreach ($summary as $label => $value)
                <div><p class="text-xs text-ink-300">{{ $label }}</p><p class="text-2xl font-semibold num">{{ $value }}</p></div>
            @endforeach
        </div>
    @endif

    <x-ui.table :paginator="$rows">
        <thead>
            <tr>
                @foreach ($report->columns() as $col => $heading)
                    <th @class(['text-right' => in_array($col, $numeric, true)])>{{ $heading }}</th>
                @endforeach
            </tr>
        </thead>
        <tbody class="divide-y divide-slate-100">
            @forelse ($rows as $row)
                <tr>
                    @foreach ($report->columns() as $col => $heading)
                        <td @class(['text-[13px]', 'text-right num' => in_array($col, $numeric, true),
                                    'font-mono text-xs' => in_array($col, ['asset_code', 'reference', 'handover', 'serial', 'employee_code'], true)])>{{ $fmt($row[$col] ?? null, $col) }}</td>
                    @endforeach
                </tr>
            @empty
                <tr><td colspan="{{ count($report->columns()) }}">
                    <x-ui.empty-state icon="search" title="No rows match these filters" description="Widen the date range or clear some filters." />
                </td></tr>
            @endforelse
        </tbody>
    </x-ui.table>
</x-layouts.app>
