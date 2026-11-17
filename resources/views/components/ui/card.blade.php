@props(['title' => null, 'description' => null, 'padding' => true, 'icon' => null])
<section {{ $attributes->merge(['class' => 'rounded-lg border border-slate-200/80 bg-white shadow-[0_1px_2px_rgba(20,33,61,0.04)]']) }}>
    @if ($title || isset($actions))
        <header @class(['flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 px-5 py-3.5', 'bg-linear-to-r from-brand-50 to-indigo-50/50' => $icon])>
            <div @class(['flex items-start gap-3' => $icon])>
                @if ($icon)<span class="mt-0.5 flex size-8 shrink-0 items-center justify-center rounded-lg bg-white text-brand-600 shadow-sm ring-1 ring-brand-100"><x-icon :name="$icon" class="size-4" /></span><div>@endif
                @if ($title)<h2 class="text-[15px] font-semibold text-ink-900">{{ $title }}</h2>@endif
                @if ($description)<p class="mt-0.5 text-xs text-slate-500">{{ $description }}</p>@endif
                @if ($icon)</div>@endif
            </div>
            @isset($actions)<div class="flex items-center gap-2">{{ $actions }}</div>@endisset
        </header>
    @endif
    <div @class(['p-5' => $padding])>
        {{ $slot }}
    </div>
</section>
