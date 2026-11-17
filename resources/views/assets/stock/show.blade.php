@php
    $low = $stock->reorder_level > 0 && $stock->quantity_on_hand <= $stock->reorder_level;
    $fill = $stock->reorder_level > 0
        ? min(100, $stock->quantity_on_hand / ($stock->reorder_level * 3) * 100)
        : ($stock->quantity_on_hand > 0 ? 100 : 0);
    // Movement type → [icon, chip classes]
    $look = [
        'receive' => ['arrow-down', 'bg-emerald-50 text-emerald-700 ring-emerald-200'],
        'issue' => ['arrow-up', 'bg-indigo-50 text-indigo-700 ring-indigo-200'],
        'return' => ['arrow-right-left', 'bg-sky-50 text-sky-700 ring-sky-200'],
        'adjust_in' => ['plus', 'bg-teal-50 text-teal-700 ring-teal-200'],
        'adjust_out' => ['pencil', 'bg-amber-50 text-amber-800 ring-amber-200'],
        'write_off' => ['trash', 'bg-red-50 text-red-700 ring-red-200'],
    ];
    $last = $totals['last'] ? \Illuminate\Support\Carbon::parse($totals['last']) : null;
@endphp
<x-layouts.app :title="$stock->category->name.' stock'" :breadcrumbs="['Item stock' => route('stock.index'), $stock->category->name.', '.$stock->unit->name => null]">
    <x-ui.page-header :title="$stock->category->name.' ledger'" :description="$stock->unit->name.', '.$stock->unit->organization->name">
        <x-ui.button variant="secondary" icon="chevron-right" :href="route('stock.index')" class="[&_svg]:rotate-180">Back to stock</x-ui.button>
    </x-ui.page-header>

    {{-- Hero: balance + totals --}}
    <section class="dash-hero relative mb-6 overflow-hidden rounded-2xl px-6 py-6 text-white sm:px-8">
        <div class="pointer-events-none absolute inset-0 opacity-[0.08]" style="background-image: radial-gradient(#fff 1px, transparent 1px); background-size: 18px 18px;"></div>
        <div class="pointer-events-none absolute -top-16 -right-10 size-64 rounded-full bg-sky-400/30 blur-3xl"></div>

        <div class="relative grid gap-6 md:grid-cols-[1fr_auto] md:items-center">
            <div class="flex items-center gap-5">
                <span class="flex size-16 shrink-0 items-center justify-center rounded-2xl bg-white/10 ring-1 ring-white/20"><x-icon name="box" class="size-8 text-sky-200" /></span>
                <div>
                    <p class="text-xs font-semibold tracking-[0.16em] text-sky-200 uppercase">In stock now</p>
                    <p class="mt-1 text-5xl leading-none font-semibold tracking-tight num">{{ number_format($stock->quantity_on_hand) }}</p>
                    <div class="mt-3 flex items-center gap-2">
                        <div class="h-1.5 w-40 overflow-hidden rounded-full bg-white/15">
                            <div class="dash-progress h-full rounded-full {{ $low ? 'bg-amber-400' : 'bg-emerald-400' }}" style="--w: {{ $fill }}%"></div>
                        </div>
                        <span class="text-xs {{ $low ? 'font-semibold text-amber-300' : 'text-brand-200' }}">
                            @if ($stock->reorder_level > 0)
                                Reorder at {{ $stock->reorder_level }}{{ $low ? ': time to reorder' : '' }}
                            @else
                                No reorder level set
                            @endif
                        </span>
                    </div>
                </div>
            </div>

            <dl class="grid grid-cols-3 gap-3">
                @foreach ([['Total in', '+'.number_format($totals['in']), 'text-emerald-300'], ['Total out', '−'.number_format($totals['out']), 'text-rose-300'], ['Movements', number_format($movements->total()), 'text-white']] as [$k, $v, $c])
                    <div class="rounded-xl border border-white/15 bg-white/10 px-4 py-3 backdrop-blur">
                        <dt class="text-[11px] tracking-wide text-brand-200 uppercase">{{ $k }}</dt>
                        <dd class="mt-0.5 text-xl font-semibold num {{ $c }}">{{ $v }}</dd>
                    </div>
                @endforeach
            </dl>
        </div>
        @if ($last)
            <p class="relative mt-4 flex items-center gap-1.5 text-xs text-brand-200"><x-icon name="clock" class="size-3.5" />Last movement {{ $last->diffForHumans() }} ({{ $last->format('d M Y, H:i') }})</p>
        @endif
    </section>

    <div class="grid gap-6 lg:grid-cols-[18rem_1fr]">
        <div class="space-y-4">
            @can('adjust', $stock)
                <x-ui.card title="Adjust stock" icon="pencil" description="For counts that differ from the record. Every adjustment needs a reason.">
                    <form method="POST" action="{{ route('stock.adjust', $stock) }}" class="space-y-4">
                        @csrf
                        <x-ui.select name="type" label="Type" required :options="$adjustTypes" />
                        <x-ui.input type="number" name="quantity" label="Quantity" required min="1" max="100000" />
                        <x-ui.input name="remarks" label="Reason" required maxlength="255" placeholder="e.g. Physical count on 15 Nov" />
                        <x-ui.button type="submit" class="w-full" icon="check">Save adjustment</x-ui.button>
                    </form>
                </x-ui.card>

                <x-ui.card title="Reorder level" icon="alert">
                    <form method="POST" action="{{ route('stock.reorder', $stock) }}" class="flex items-end gap-2">
                        @csrf
                        @method('PATCH')
                        <x-ui.input type="number" name="reorder_level" label="Warn when stock falls to" :value="$stock->reorder_level" min="0" max="100000" class="flex-1" />
                        <x-ui.button type="submit" variant="secondary">Save</x-ui.button>
                    </form>
                </x-ui.card>
            @else
                <x-ui.card title="About this ledger" icon="info">
                    <p class="text-sm text-slate-600">Every receipt, handover issue, takeover return and adjustment is recorded here with the balance after it.</p>
                </x-ui.card>
            @endcan
        </div>

        <x-ui.table :paginator="$movements" title="Stock movements" search-placeholder="Search movements…">
            <thead><tr><th>Date</th><th>Movement</th><th class="text-right">Change</th><th class="text-right">Balance</th><th>Reference / remarks</th><th>By</th></tr></thead>
            <tbody class="divide-y divide-slate-100">
                @forelse ($movements as $m)
                    @php [$icon, $chip] = $look[$m->type->value] ?? ['list', 'bg-slate-100 text-slate-700 ring-slate-200']; @endphp
                    <tr>
                        <td class="whitespace-nowrap">
                            <span class="block text-[13px] font-medium text-ink-900">{{ $m->created_at->format('d M Y') }}</span>
                            <span class="text-xs text-slate-500">{{ $m->created_at->format('H:i') }}</span>
                        </td>
                        <td>
                            <span class="inline-flex items-center gap-1.5 rounded-full px-2.5 py-1 text-xs font-semibold ring-1 ring-inset whitespace-nowrap {{ $chip }}">
                                <x-icon :name="$icon" class="size-3.5" />{{ $m->type->label() }}
                            </span>
                        </td>
                        <td class="text-right">
                            <span class="inline-block min-w-12 rounded-md px-2 py-0.5 text-center text-sm font-bold num {{ $m->quantity_change > 0 ? 'bg-emerald-50 text-emerald-700' : 'bg-red-50 text-red-700' }}">
                                {{ $m->quantity_change > 0 ? '+' : '−' }}{{ abs($m->quantity_change) }}
                            </span>
                        </td>
                        <td class="text-right text-base font-semibold text-ink-900 num">{{ number_format($m->balance_after) }}</td>
                        <td class="max-w-xs text-xs text-slate-600">
                            @if ($m->reference?->reference_no)<span class="mb-0.5 inline-block rounded bg-slate-100 px-1.5 py-0.5 font-mono text-[11px] text-ink-700">{{ $m->reference->reference_no }}</span>@endif
                            <span class="block">{{ $m->remarks }}</span>
                        </td>
                        <td class="whitespace-nowrap">
                            <span class="flex items-center gap-2 text-xs text-slate-700">
                                <span class="flex size-6 items-center justify-center rounded-full bg-brand-50 text-[10px] font-bold text-brand-700">{{ Str::upper(Str::substr($m->performer?->name ?? 'S', 0, 1)) }}</span>
                                {{ $m->performer?->name ?? 'System' }}
                            </span>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6"><x-ui.empty-state icon="list" title="No movements yet" /></td></tr>
                @endforelse
            </tbody>
        </x-ui.table>
    </div>
</x-layouts.app>
