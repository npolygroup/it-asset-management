@php
    $isLow = fn ($s) => $s->reorder_level > 0 && $s->quantity_on_hand <= $s->reorder_level;
    $fillOf = fn ($s) => $s->reorder_level > 0
        ? min(100, $s->quantity_on_hand / ($s->reorder_level * 3) * 100)
        : ($s->quantity_on_hand > 0 ? 100 : 0);
    $all = $stocks->flatten(2);
    $orgCount = $stocks->count();
@endphp
<x-layouts.app title="Item stock" :breadcrumbs="['Asset management' => null, 'Item stock' => null]">
    <div x-data="{ receive: @js($errors->hasAny(['unit_id', 'device_category_id', 'quantity'])) }" data-search-scope>
        <x-ui.page-header title="Item stock" description="Quantity items such as laptop bags, keyboards and pen drives, counted per unit.">
            @can('receive', App\Models\ItemStock::class)
                <x-ui.button icon="plus" @click="receive = true">Receive stock</x-ui.button>
            @endcan
        </x-ui.page-header>

        {{-- Summary --}}
        <div class="mb-5 grid grid-cols-2 gap-3 lg:grid-cols-4">
            @foreach ([
                ['Organizations', $orgCount, 'building', 'bg-brand-50 text-brand-600'],
                ['Units', $stocks->sum(fn ($u) => $u->count()), 'factory', 'bg-sky-50 text-sky-600'],
                ['Units in store', number_format($all->sum('quantity_on_hand')), 'box', 'bg-emerald-50 text-emerald-600'],
                ['Need reordering', $lowCount, 'alert', $lowCount ? 'bg-amber-50 text-amber-600' : 'bg-slate-50 text-slate-400'],
            ] as [$label, $value, $icon, $tone])
                <div class="flex items-center gap-3 rounded-xl border border-slate-200/80 bg-white px-4 py-3.5 shadow-[0_1px_2px_rgba(20,33,61,0.04)]">
                    <span class="flex size-10 shrink-0 items-center justify-center rounded-lg {{ $tone }}"><x-icon :name="$icon" class="size-5" /></span>
                    <div>
                        <p class="text-xl leading-tight font-bold text-ink-900 num">{{ $value }}</p>
                        <p class="text-xs text-slate-500">{{ $label }}</p>
                    </div>
                </div>
            @endforeach
        </div>

        {{-- Filters --}}
        <div class="mb-5 flex flex-wrap items-center gap-3 rounded-xl border border-slate-200/80 bg-white px-4 py-3">
            <form method="GET" class="flex flex-wrap items-center gap-2">
                <x-ui.select name="unit" :options="$units->pluck('name', 'id')" :selected="$filters['unit'] ?? null" placeholder="All units" aria-label="Unit" data-autosubmit class="w-56" />
                <label class="flex cursor-pointer items-center gap-2 rounded-md border border-slate-300 bg-white px-3 py-2 text-sm text-slate-700 hover:border-slate-400">
                    <input type="checkbox" name="low" value="1" @checked($filters['low'] ?? false) data-autosubmit class="accent-brand-700">
                    Only at or below reorder level
                </label>
            </form>
            @if ($all->isNotEmpty())
                <x-ui.table-search placeholder="Search items…" class="sm:ml-auto" />
            @endif
        </div>

        @forelse ($stocks as $orgName => $orgUnits)
            @php
                $orgItems = $orgUnits->flatten(1);
                $orgLow = $orgItems->filter($isLow)->count();
            @endphp
            <section x-data="{ open: true }" @table-search.window="if ($event.detail) open = true" data-search-group class="mb-5 overflow-hidden rounded-2xl border border-slate-200/80 bg-white shadow-[0_1px_2px_rgba(20,33,61,0.04),0_10px_28px_-18px_rgba(20,33,61,0.25)]">
                {{-- Organization header (toggles the section) --}}
                <button type="button" @click="open = !open" :aria-expanded="open"
                        class="flex w-full items-center gap-4 bg-linear-to-r from-brand-50 via-white to-white px-5 py-4 text-left transition-colors hover:from-brand-100/70">
                    <span class="flex size-11 shrink-0 items-center justify-center rounded-xl bg-brand-700 text-white shadow-sm shadow-brand-900/30">
                        <x-icon name="building" class="size-5" />
                    </span>
                    <div class="min-w-0 flex-1">
                        <h2 class="truncate text-base font-semibold text-ink-900">{{ $orgName }}</h2>
                        <p class="mt-0.5 flex flex-wrap gap-x-3 text-xs text-slate-500">
                            <span>{{ $orgUnits->count() }} {{ Str::plural('unit', $orgUnits->count()) }}</span>
                            <span>{{ $orgItems->count() }} {{ Str::plural('item', $orgItems->count()) }}</span>
                            <span><strong class="font-semibold text-ink-700 num">{{ number_format($orgItems->sum('quantity_on_hand')) }}</strong> in store</span>
                        </p>
                    </div>
                    @if ($orgLow)
                        <x-ui.badge tone="amber">{{ $orgLow }} low</x-ui.badge>
                    @else
                        <x-ui.badge tone="green">Stock OK</x-ui.badge>
                    @endif
                    <span class="flex size-8 items-center justify-center rounded-full border border-slate-200 bg-white text-slate-500">
                        <x-icon name="chevron-down" class="size-4 transition-transform duration-200" ::class="open ? 'rotate-180' : ''" />
                    </span>
                </button>

                <div x-show="open" x-collapse>
                    <div class="space-y-4 border-t border-slate-100 bg-slate-50/50 p-4">
                        @foreach ($orgUnits as $unitName => $rows)
                            <div data-search-group class="overflow-hidden rounded-xl border border-slate-200/80 bg-white">
                                <div class="flex items-center gap-2 border-b border-slate-100 px-4 py-2.5">
                                    <x-icon name="factory" class="size-4 text-sky-600" />
                                    <h3 class="text-sm font-semibold text-ink-800">{{ $unitName }}</h3>
                                    <span class="ml-auto text-xs text-slate-500">{{ $rows->count() }} {{ Str::plural('item', $rows->count()) }}</span>
                                </div>
                                <div class="overflow-x-auto">
                                    <table class="data-table">
                                        <thead><tr><th>Item</th><th class="text-right">In stock</th><th class="text-right">Reorder level</th><th>Level</th><th class="text-right"><span class="sr-only">Actions</span></th></tr></thead>
                                        <tbody class="divide-y divide-slate-100">
                                            @foreach ($rows as $stock)
                                                @php $low = $isLow($stock); @endphp
                                                <tr>
                                                    <td>
                                                        <span class="flex items-center gap-2.5">
                                                            <span class="flex size-8 items-center justify-center rounded-lg {{ $low ? 'bg-amber-50 text-amber-600' : 'bg-emerald-50 text-emerald-600' }}"><x-icon name="box" class="size-4" /></span>
                                                            <span class="font-medium text-ink-900">{{ $stock->category->name }}</span>
                                                        </span>
                                                    </td>
                                                    <td class="text-right">
                                                        <span class="text-base font-bold num {{ $low ? 'text-amber-700' : 'text-ink-900' }}">{{ number_format($stock->quantity_on_hand) }}</span>
                                                    </td>
                                                    <td class="text-right text-slate-500 num">{{ $stock->reorder_level ?: '—' }}</td>
                                                    <td class="w-56">
                                                        <div class="flex items-center gap-2">
                                                            <div class="h-2 flex-1 overflow-hidden rounded-full bg-slate-100">
                                                                <div class="h-full rounded-full {{ $low ? 'bg-linear-to-r from-amber-400 to-amber-600' : 'bg-linear-to-r from-emerald-400 to-teal-600' }}" style="width: {{ $fillOf($stock) }}%"></div>
                                                            </div>
                                                            <span class="w-14 text-right text-[11px] font-semibold {{ $low ? 'text-amber-700' : 'text-emerald-700' }}">{{ $low ? 'Reorder' : 'OK' }}</span>
                                                        </div>
                                                    </td>
                                                    <td class="text-right"><x-ui.button variant="secondary" size="sm" :href="route('stock.show', $stock)" icon="list">Ledger</x-ui.button></td>
                                                </tr>
                                            @endforeach
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        @endforeach
                    </div>
                </div>
            </section>
        @empty
            <x-ui.card>
                <x-ui.empty-state icon="box" title="No stock recorded yet" description="Receive laptop bags, keyboards, mice or pen drives into a unit to start counting them.">
                    @can('receive', App\Models\ItemStock::class)
                        <x-ui.button size="sm" icon="plus" @click="receive = true">Receive stock</x-ui.button>
                    @endcan
                </x-ui.empty-state>
            </x-ui.card>
        @endforelse

        @can('receive', App\Models\ItemStock::class)
            <div x-cloak x-show="receive" class="fixed inset-0 z-50 flex items-center justify-center p-4" role="dialog" aria-modal="true" aria-labelledby="receive-title" @keydown.escape.window="receive = false">
                <div class="absolute inset-0 bg-slate-900/50" @click="receive = false"></div>
                <form method="POST" action="{{ route('stock.receive') }}" class="relative w-full max-w-md rounded-lg bg-white shadow-xl">
                    @csrf
                    <div class="border-b border-slate-200 px-6 py-4">
                        <h3 id="receive-title" class="text-base font-semibold text-ink-900">Receive stock</h3>
                        <p class="text-xs text-slate-500">Adds items to a unit's store.</p>
                    </div>
                    <div class="space-y-4 px-6 py-5">
                        <x-ui.select name="unit_id" label="Unit" required placeholder="— Select unit —" :options="$units->pluck('name', 'id')" :selected="$units->count() === 1 ? $units->first()->id : null" />
                        <x-ui.select name="device_category_id" label="Item" required placeholder="— Select item —" :options="$categories" />
                        <x-ui.input type="number" name="quantity" label="Quantity" required min="1" max="100000" />
                        <x-ui.input name="remarks" label="Remarks" maxlength="255" placeholder="e.g. Purchase order or supplier invoice number" />
                    </div>
                    <div class="flex justify-end gap-2 border-t border-slate-200 px-6 py-4">
                        <x-ui.button variant="secondary" @click="receive = false">Cancel</x-ui.button>
                        <x-ui.button type="submit" icon="plus">Receive</x-ui.button>
                    </div>
                </form>
            </div>
        @endcan
    </div>
</x-layouts.app>
