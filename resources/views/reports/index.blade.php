@php
    // Group → [icon, icon tile, accent bar, hover ring, text]
    $look = [
        'Assets' => ['cpu', 'bg-brand-600 text-white shadow-brand-900/25', 'from-brand-500 to-sky-400', 'hover:border-brand-300', 'text-brand-700'],
        'Employees' => ['id-card', 'bg-violet-600 text-white shadow-violet-900/25', 'from-violet-500 to-fuchsia-400', 'hover:border-violet-300', 'text-violet-700'],
        'Summaries' => ['chart', 'bg-emerald-600 text-white shadow-emerald-900/25', 'from-emerald-500 to-teal-400', 'hover:border-emerald-300', 'text-emerald-700'],
        'Transactions' => ['arrow-right-left', 'bg-orange-500 text-white shadow-orange-900/25', 'from-orange-500 to-amber-400', 'hover:border-orange-300', 'text-orange-700'],
    ];
    $fallback = ['list', 'bg-slate-600 text-white shadow-slate-900/25', 'from-slate-500 to-slate-400', 'hover:border-slate-300', 'text-slate-700'];
    $total = collect($groups)->sum(fn ($r) => count($r));
    $haystack = fn ($report) => Str::lower($report->title().' '.$report->description());
    $allTexts = collect($groups)->flatten(1)->map($haystack)->values();
@endphp
<x-layouts.app title="Reports" :breadcrumbs="['Reports' => null]">
    <div x-data="{ q: '' }">
        {{-- Header --}}
        <section class="dash-hero relative mb-6 overflow-hidden rounded-2xl px-6 py-7 text-white sm:px-8">
            <div class="pointer-events-none absolute inset-0 opacity-[0.08]" style="background-image: radial-gradient(#fff 1px, transparent 1px); background-size: 18px 18px;"></div>
            <div class="pointer-events-none absolute -top-16 -right-10 size-64 rounded-full bg-sky-400/30 blur-3xl"></div>
            <div class="pointer-events-none absolute -bottom-24 left-1/3 size-56 rounded-full bg-accent-500/20 blur-3xl"></div>
            <div class="relative flex flex-wrap items-end justify-between gap-5">
                <div class="flex items-center gap-4">
                    <span class="flex size-14 items-center justify-center rounded-2xl bg-white/10 ring-1 ring-white/20"><x-icon name="pie" class="size-7 text-sky-200" /></span>
                    <div>
                        <h1 class="text-[1.75rem] leading-tight font-semibold !text-white">Reports</h1>
                        <p class="mt-1 max-w-xl text-sm text-brand-200">{{ $total }} reports in {{ count($groups) }} groups. Each covers only the organizations and units you can access. Open one to filter, then print or export it.</p>
                    </div>
                </div>
                <div class="relative w-full sm:w-80">
                    <x-icon name="search" class="pointer-events-none absolute top-1/2 left-3.5 size-4 -translate-y-1/2 text-brand-200" />
                    <input type="search" x-model="q" placeholder="Find a report…" aria-label="Find a report"
                           class="block w-full rounded-xl border border-white/20 bg-white/10 py-2.5 pr-3 pl-10 text-sm text-white placeholder:text-brand-200/70 backdrop-blur focus:border-white/50 focus:bg-white/15 focus:ring-4 focus:ring-white/15 focus:outline-none">
                </div>
            </div>
        </section>

        <div class="space-y-8">
            @foreach ($groups as $group => $reports)
                @php [$icon, $tile, $bar, $hover, $text] = $look[$group] ?? $fallback; @endphp
                <section aria-labelledby="g-{{ Str::slug($group) }}"
                         x-show="!q || @js(collect($reports)->map($haystack)->values()).some((t) => t.includes(q.toLowerCase()))">
                    <div class="mb-3 flex items-center gap-3">
                        <span class="flex size-9 items-center justify-center rounded-xl shadow-md {{ $tile }}"><x-icon :name="$icon" class="size-[18px]" /></span>
                        <h2 id="g-{{ Str::slug($group) }}" class="text-base font-semibold text-ink-900">{{ $group }}</h2>
                        <span class="rounded-full bg-white px-2 py-0.5 text-xs font-semibold text-slate-500 ring-1 ring-slate-200 num">{{ count($reports) }}</span>
                        <span class="ml-2 h-px flex-1 bg-linear-to-r from-slate-200 to-transparent"></span>
                    </div>

                    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
                        @foreach ($reports as $report)
                            <a href="{{ route('reports.show', $report->key()) }}" data-report
                               x-show="!q || @js($haystack($report)).includes(q.toLowerCase())"
                               class="dash-card group relative flex flex-col overflow-hidden rounded-2xl border border-slate-200/80 bg-white p-5 {{ $hover }} focus:outline-none focus-visible:ring-4 focus-visible:ring-brand-500/25">
                                <span class="absolute inset-x-0 top-0 h-1 bg-linear-to-r {{ $bar }} opacity-70 transition-opacity group-hover:opacity-100"></span>
                                <div class="flex items-start gap-3.5">
                                    <span class="flex size-10 shrink-0 items-center justify-center rounded-xl bg-slate-50 ring-1 ring-slate-200/80 transition-colors group-hover:bg-white {{ $text }}">
                                        <x-icon :name="$icon" class="size-5" />
                                    </span>
                                    <div class="min-w-0 flex-1">
                                        <p class="text-[15px] font-semibold text-ink-900 group-hover:text-brand-700">{{ $report->title() }}</p>
                                        <p class="mt-1 text-[13px] leading-relaxed text-slate-500">{{ $report->description() }}</p>
                                    </div>
                                </div>
                                <span class="mt-4 inline-flex items-center gap-1 self-end text-xs font-semibold {{ $text }} opacity-70 transition-all group-hover:gap-2 group-hover:opacity-100">
                                    Open report <x-icon name="chevron-right" class="size-3.5" />
                                </span>
                            </a>
                        @endforeach
                    </div>
                </section>
            @endforeach
        </div>

        <div x-cloak x-show="q && !@js($allTexts).some((t) => t.includes(q.toLowerCase()))" class="rounded-2xl border border-dashed border-slate-300 bg-white py-12 text-center">
            <x-icon name="search" class="mx-auto size-6 text-slate-300" />
            <p class="mt-2 text-sm text-slate-500">No report matches “<span x-text="q"></span>”.</p>
        </div>
    </div>
</x-layouts.app>
