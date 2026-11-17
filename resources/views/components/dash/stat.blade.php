@props(['label', 'value', 'icon', 'tone' => 'brand', 'href' => null, 'hint' => null])
{{-- Small icon KPI tile for the secondary figures row. --}}
@php
    $tones = [
        'brand' => 'from-brand-500 to-brand-700 shadow-brand-500/30',
        'emerald' => 'from-emerald-400 to-teal-600 shadow-emerald-500/30',
        'amber' => 'from-amber-400 to-orange-500 shadow-amber-500/30',
        'violet' => 'from-violet-500 to-indigo-600 shadow-violet-500/30',
        'rose' => 'from-rose-400 to-red-600 shadow-rose-500/30',
        'sky' => 'from-sky-400 to-blue-600 shadow-sky-500/30',
    ];
    $tag = $href ? 'a' : 'div';
@endphp
<{{ $tag }} @if ($href) href="{{ $href }}" @endif {{ $attributes->merge(['class' => 'dash-card group flex items-center gap-4 rounded-2xl border border-slate-200/70 bg-white p-4']) }}>
    <span class="flex size-12 shrink-0 items-center justify-center rounded-xl bg-linear-to-br text-white shadow-lg {{ $tones[$tone] ?? $tones['brand'] }}">
        <x-icon :name="$icon" class="size-6" />
    </span>
    <span class="min-w-0">
        <span class="block truncate text-[12px] font-semibold tracking-wide text-slate-500 uppercase">{{ $label }}</span>
        <span class="mt-0.5 block text-2xl leading-tight font-bold text-ink-900 num">{{ $value }}</span>
        @if ($hint)<span class="block truncate text-xs text-slate-400">{{ $hint }}</span>@endif
    </span>
</{{ $tag }}>
