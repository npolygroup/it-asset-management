@props(['label', 'value', 'icon' => 'info', 'tone' => 'brand', 'hint' => null])
@php
    $tones = [
        'brand' => 'bg-brand-50 text-brand-700',
        'green' => 'bg-emerald-50 text-emerald-700',
        'amber' => 'bg-amber-50 text-amber-700',
        'red' => 'bg-red-50 text-red-700',
        'slate' => 'bg-slate-100 text-slate-600',
    ];
@endphp
<div {{ $attributes->merge(['class' => 'rounded-lg border border-slate-200 bg-white p-4 shadow-xs']) }}>
    <div class="flex items-start justify-between gap-3">
        <p class="text-xs font-medium text-slate-500">{{ $label }}</p>
        <span class="flex size-8 items-center justify-center rounded-md {{ $tones[$tone] ?? $tones['brand'] }}">
            <x-icon :name="$icon" class="size-4" />
        </span>
    </div>
    <p class="mt-1 text-2xl font-semibold tracking-tight text-slate-900 tabular-nums">{{ $value }}</p>
    @if ($hint)<p class="mt-1 text-xs text-slate-500">{{ $hint }}</p>@endif
</div>
