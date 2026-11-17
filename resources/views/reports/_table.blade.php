{{-- Shared by the print view and the PDF (DomPDF supports only simple CSS: no grid/flex). --}}
@php
    $numeric = $report->numericColumns();
    $fmt = fn ($v, $col) => $v === null || $v === '' ? '' : (in_array($col, $numeric, true) && is_numeric($v)
        ? (is_float($v) ? number_format($v, 2) : number_format($v)) : $v);
@endphp
<div class="rep-head">
    <p class="rep-org">Department of IT &amp; MIS</p>
    <h1 class="rep-title">{{ $report->title() }}</h1>
    <p class="rep-meta">{{ $filterText }}</p>
    <p class="rep-meta">Generated {{ now()->format('d M Y, H:i') }} by {{ $generatedBy }}. {{ number_format($total) }} {{ Str::plural('row', $total) }}.</p>
    @if ($summary)
        <p class="rep-summary">@foreach ($summary as $label => $value)<span>{{ $label }}: <strong>{{ $value }}</strong></span>@endforeach</p>
    @endif
    @if ($truncated)
        <p class="rep-warn">Only the first {{ number_format(\App\Reports\Report::PRINT_LIMIT) }} rows are shown. Use the Excel export for the complete list.</p>
    @endif
</div>
<table class="rep-table">
    <thead><tr>@foreach ($report->columns() as $col => $heading)<th class="{{ in_array($col, $numeric, true) ? 'r' : '' }}">{{ $heading }}</th>@endforeach</tr></thead>
    <tbody>
        @forelse ($rows as $row)
            <tr>@foreach ($report->columns() as $col => $heading)<td class="{{ in_array($col, $numeric, true) ? 'r' : '' }}">{{ $fmt($row[$col] ?? null, $col) }}</td>@endforeach</tr>
        @empty
            <tr><td colspan="{{ count($report->columns()) }}">No rows match these filters.</td></tr>
        @endforelse
    </tbody>
</table>
