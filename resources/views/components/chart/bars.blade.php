@props(['rows', 'title', 'description' => null, 'unit' => 'devices', 'href' => null, 'icon' => 'chart'])
{{--
    Horizontal single-series bar list (magnitude by length). One series, so no legend;
    the title names it. Values are printed as a text column, which doubles as the table view.
    Thin 10px bars, 4px rounded data end anchored to the baseline, hover shows the share.
--}}
@php
    $max = max(1, collect($rows)->max('value'));
    $sum = max(1, collect($rows)->sum('value'));
@endphp
<x-ui.card :title="$title" :description="$description" :padding="false" :icon="$icon" {{ $attributes }}>
    @if (collect($rows)->sum('value') === 0)
        <p class="px-5 py-8 text-center text-sm text-slate-500">No devices to show yet.</p>
    @else
        <ul class="space-y-0.5 px-5 py-4" role="list">
            @foreach ($rows as $row)
                @php $pct = round($row['value'] / $sum * 100); @endphp
                <li class="group relative grid grid-cols-[minmax(0,9rem)_1fr_3rem] items-center gap-3 rounded py-1.5"
                    title="{{ $row['label'] }}: {{ number_format($row['value']) }} {{ $unit }} ({{ $pct }}%)">
                    <span class="truncate text-[13px] text-slate-700">{{ $row['label'] }}</span>
                    <span class="relative h-2.5 rounded-r-[4px] bg-ink-50">
                        <span class="absolute inset-y-0 left-0 rounded-r-[4px] {{ $row['label'] === 'Other' ? 'bg-ink-300' : 'bg-series-1' }} transition-opacity group-hover:opacity-80"
                              style="width: {{ max(1.5, $row['value'] / $max * 100) }}%"></span>
                        <span class="pointer-events-none absolute -top-7 left-0 hidden rounded bg-ink-900 px-2 py-0.5 text-[11px] whitespace-nowrap text-white shadow group-hover:block">
                            {{ number_format($row['value']) }} {{ $unit }}, {{ $pct }}% of total
                        </span>
                    </span>
                    <span class="text-right text-[13px] font-semibold text-ink-900 num">{{ number_format($row['value']) }}</span>
                </li>
            @endforeach
        </ul>
    @endif
</x-ui.card>
