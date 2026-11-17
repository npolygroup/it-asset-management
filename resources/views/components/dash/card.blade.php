@props(['title', 'icon' => 'chart', 'tone' => 'brand', 'live' => false])
{{-- Dashboard summary card: tinted header band with icon, body, and an optional dashed-rule footer. --}}
@php
    $tones = [
        'brand' => ['from-brand-50 to-indigo-50/60', 'text-brand-800', 'text-brand-600'],
        'emerald' => ['from-emerald-50 to-teal-50/60', 'text-emerald-800', 'text-emerald-600'],
        'amber' => ['from-amber-50 to-orange-50/60', 'text-amber-800', 'text-amber-600'],
        'amber-light' => ['from-white to-slate-50/70', 'text-amber-800', 'text-amber-600'],
        'violet' => ['from-violet-50 to-indigo-50/60', 'text-violet-800', 'text-violet-600'],
        'rose' => ['from-rose-50 to-red-50/60', 'text-rose-800', 'text-rose-600'],
    ];
    [$band, $text, $iconColor] = $tones[$tone] ?? $tones['brand'];
@endphp
<section {{ $attributes->merge(['class' => 'dash-card group flex flex-col overflow-hidden rounded-2xl border border-slate-200/70 bg-white']) }}>
    <header class="flex items-center gap-2.5 border-b border-slate-100 bg-linear-to-r {{ $band }} px-5 py-3.5">
        <x-icon :name="$icon" class="size-[18px] {{ $iconColor }}" />
        <h2 class="truncate text-[13px] font-bold tracking-[0.08em] uppercase {{ $text }}">{{ $title }}</h2>
        @if ($live)
            <span class="ml-auto flex size-5 items-center justify-center rounded-full bg-red-100" title="Live: today's figures">
                <span class="dash-live size-2 rounded-full bg-red-500"></span>
            </span>
        @endif
    </header>

    <div class="flex flex-1 flex-col p-5">
        {{ $slot }}

        @isset($footer)
            <div class="mt-auto flex items-center justify-between gap-3 border-t border-dashed border-slate-200 pt-4">
                {{ $footer }}
            </div>
        @endisset
    </div>
</section>
