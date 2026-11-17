@props(['label', 'value', 'icon' => null, 'tone' => 'brand', 'href' => null])
{{-- Coloured headline figure inside a dashboard card. --}}
@php
    $tones = [
        'brand' => 'border-brand-200/80 bg-brand-50/70 text-brand-700',
        'emerald' => 'border-emerald-200 bg-emerald-50/70 text-emerald-600',
        'red' => 'border-red-200 bg-red-50/70 text-red-600',
        'amber' => 'border-amber-200 bg-amber-50/70 text-amber-600',
        'orange' => 'border-orange-200 bg-orange-50/70 text-orange-600',
        'indigo' => 'border-indigo-200 bg-indigo-50/70 text-indigo-600',
        'violet' => 'border-violet-200 bg-violet-50/70 text-violet-600',
    ];
    $tag = $href ? 'a' : 'div';
@endphp
<{{ $tag }} @if ($href) href="{{ $href }}" @endif
    {{ $attributes->merge(['class' => 'dash-tile block rounded-xl border px-3 py-3.5 text-center transition '.($tones[$tone] ?? $tones['brand']).($href ? ' hover:shadow-md hover:-translate-y-0.5' : '')]) }}>
    <p class="flex items-center justify-center gap-1.5 text-[11.5px] font-semibold tracking-wide uppercase">
        @if ($icon)<x-icon :name="$icon" class="size-3.5" />@endif{{ $label }}
    </p>
    <p class="mt-1 text-[1.9rem] leading-none font-bold tracking-tight num">{{ $value }}</p>
</{{ $tag }}>
