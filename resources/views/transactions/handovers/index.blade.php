@php
    $current = $filters['status'] ?? null;
    $tone = fn ($s) => match ($s->value) { 'completed' => 'green', 'draft' => 'amber', default => 'slate' };
    $tabs = [null => 'All'] + App\Enums\TransactionStatus::options();
    $canCreate = auth()->user()->can('create', App\Models\Handover::class);
@endphp
<x-layouts.app title="Handover" :breadcrumbs="['Asset management' => null, 'Handover' => null]">
    <x-ui.page-header title="Handover" description="Equipment issued to employees. Completed handovers can be printed for signature.">
        @if ($canCreate)
            <x-ui.button :href="route('handovers.create')" icon="plus" @click.prevent="$dispatch('open-handover-modal', {})">New handover</x-ui.button>
        @endif
    </x-ui.page-header>

    <div class="mb-4 flex gap-1 border-b border-slate-200" role="tablist">
        @foreach ($tabs as $key => $label)
            <a href="{{ route('handovers.index', array_filter(['status' => $key ?: null, 'search' => $filters['search'] ?? null])) }}" role="tab"
               @if ($current === ($key ?: null)) aria-selected="true" @endif
               @class(['-mb-px border-b-2 px-4 py-2 text-sm font-medium',
                       'border-brand-600 text-ink-900' => $current === ($key ?: null),
                       'border-transparent text-slate-500 hover:text-slate-800' => $current !== ($key ?: null)])>
                {{ $label }}
                @if ($key)<span class="ml-1 rounded-full bg-slate-100 px-1.5 text-xs text-slate-500 num">{{ $counts[$key] ?? 0 }}</span>@endif
            </a>
        @endforeach
    </div>

    <x-ui.table :paginator="$handovers">
        <x-slot:toolbar>
            <form method="GET" class="grid gap-3 sm:grid-cols-[2fr_1fr_1fr_auto]">
                @if ($current)<input type="hidden" name="status" value="{{ $current }}">@endif
                <input type="search" name="search" value="{{ $filters['search'] ?? '' }}" maxlength="100" placeholder="Reference, employee ID, name or serial" class="form-control" aria-label="Search handovers">
                <input type="date" name="from" value="{{ $filters['from'] ?? '' }}" class="form-control" aria-label="From date">
                <input type="date" name="to" value="{{ $filters['to'] ?? '' }}" class="form-control" aria-label="To date">
                <x-ui.button type="submit" variant="secondary" icon="filter">Filter</x-ui.button>
            </form>
        </x-slot:toolbar>
        <thead><tr><th>Reference</th><th>Employee</th><th>Date</th><th class="text-right">Items</th><th>Handed over by</th><th>Status</th><th class="w-20 text-center">Action</th></tr></thead>
        <tbody class="divide-y divide-slate-100">
            @forelse ($handovers as $h)
                @php $isDraft = $h->status->value === 'draft'; @endphp
                <tr>
                    <td><a href="{{ route('handovers.show', $h) }}" class="font-mono text-[13px] font-semibold text-brand-700 hover:underline">{{ $h->reference_no }}</a></td>
                    <td>{{ $h->employee->name }}<span class="block text-xs text-slate-500">{{ $h->employee->employee_code }}{{ ($h->employee_snapshot['designation'] ?? '') ? ', '.$h->employee_snapshot['designation'] : '' }}</span></td>
                    <td class="text-[13px] whitespace-nowrap">{{ $h->handover_date->format('d M Y') }}</td>
                    <td class="text-right num">{{ $h->items_count }}</td>
                    <td class="text-[13px]">{{ $h->handedOverBy->name }}</td>
                    <td><x-ui.badge :tone="$tone($h->status)">{{ $h->status->label() }}</x-ui.badge></td>
                    <td class="text-center">
                        @can('update', $h)
                            {{-- Targets for the confirm dialog (the menu itself is teleported to <body>). --}}
                            <form id="ho-complete-{{ $h->id }}" method="POST" action="{{ route('handovers.complete', $h) }}" class="hidden">@csrf</form>
                            <form id="ho-cancel-{{ $h->id }}" method="POST" action="{{ route('handovers.cancel', $h) }}" class="hidden">@csrf</form>
                        @endcan
                        <x-ui.row-actions :label="'Actions for '.$h->reference_no">
                            <x-ui.menu-item :href="route('handovers.show', $h)" icon="eye">View</x-ui.menu-item>
                            <x-ui.menu-item :href="route('handovers.print', $h)" icon="copy" target="_blank">Print form</x-ui.menu-item>
                            @can('update', $h)
                                <div class="my-1 border-t border-slate-100"></div>
                                <x-ui.menu-item :href="route('handovers.edit', $h)" icon="pencil"
                                                @click.prevent="$dispatch('open-handover-modal', { url: '{{ route('handovers.edit', $h) }}' })">Edit draft</x-ui.menu-item>
                                <x-ui.menu-item icon="check"
                                                @click="$dispatch('confirm', { title: 'Complete {{ $h->reference_no }}?', message: 'The items will be assigned to {{ addslashes($h->employee->name) }}. Device availability is checked again now.', confirmLabel: 'Complete handover', tone: 'brand', form: document.getElementById('ho-complete-{{ $h->id }}') })">Complete</x-ui.menu-item>
                                <x-ui.menu-item icon="x" :danger="true"
                                                @click="$dispatch('confirm', { title: 'Cancel draft {{ $h->reference_no }}?', message: 'The draft is kept for the record but can no longer be completed.', confirmLabel: 'Cancel draft', form: document.getElementById('ho-cancel-{{ $h->id }}') })">Cancel draft</x-ui.menu-item>
                            @endcan
                            @if (! $isDraft && $h->status->value === 'completed' && auth()->user()->can('create', App\Models\Takeover::class))
                                <div class="my-1 border-t border-slate-100"></div>
                                <x-ui.menu-item :href="route('takeovers.index', ['open' => 'create', 'employee' => $h->employee_id])" icon="arrow-down">Record takeover</x-ui.menu-item>
                            @endif
                        </x-ui.row-actions>
                    </td>
                </tr>
            @empty
                <tr><td colspan="7">
                    <x-ui.empty-state icon="arrow-up" title="No handovers found" description="Record a handover when IT issues equipment to an employee.">
                        @if ($canCreate)<x-ui.button size="sm" icon="plus" :href="route('handovers.create')" @click.prevent="$dispatch('open-handover-modal', {})">New handover</x-ui.button>@endif
                    </x-ui.empty-state>
                </td></tr>
            @endforelse
        </tbody>
    </x-ui.table>

    @if ($canCreate)
        @php
            $config = [
                'availableUrl' => route('handovers.available-devices'),
                'stockUrl' => route('handovers.stock-levels'),
                'storeUrl' => route('handovers.store'),
                'lookupScope' => 'handover-modal',
            ];
        @endphp
        <div x-data="transactionModal(@js(['loadEvent' => 'handover-load', 'createTitle' => 'New handover', 'autoOpen' => $autoOpen ? (object) [] : null]))"
             @open-handover-modal.window="show($event.detail)">
            <x-ui.dialog size="max-w-6xl" icon="arrow-up" labelledby="handover-modal-title">
                <x-slot:title><span x-text="title">New handover</span></x-slot:title>
                <x-slot:subtitle>Devices become Assigned only when you complete the handover.</x-slot:subtitle>
                <div x-show="loading" class="absolute inset-0 z-20 flex items-center justify-center bg-white/80 text-sm text-slate-500"><span class="spinner"></span><span class="ml-2.5 font-medium">Loading…</span></div>
                <p x-show="error" x-text="error" class="mx-6 mt-5 rounded-md bg-red-50 px-3 py-2 text-sm text-red-700"></p>
                @include('transactions.handovers._form', [
                    'config' => $config,
                    'selectedEmployee' => null,
                    'lookupScope' => 'handover-modal',
                    'inModal' => true,
                    'cancelUrl' => null,
                ])
            </x-ui.dialog>
        </div>
    @endif
</x-layouts.app>
