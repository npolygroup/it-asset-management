@php $canCreate = auth()->user()->can('create', App\Models\Takeover::class); @endphp
<x-layouts.app title="Takeover" :breadcrumbs="['Asset management' => null, 'Takeover' => null]">
    <x-ui.page-header title="Takeover" description="Equipment returned to IT by employees.">
        @if ($canCreate)
            <x-ui.button :href="route('takeovers.create')" icon="plus" @click.prevent="$dispatch('open-takeover-modal', {})">New takeover</x-ui.button>
        @endif
    </x-ui.page-header>

    <x-ui.table :paginator="$takeovers">
        <x-slot:toolbar>
            <form method="GET" class="grid gap-3 sm:grid-cols-[2fr_1fr_1fr_1fr_auto]">
                <input type="search" name="search" value="{{ $filters['search'] ?? '' }}" maxlength="100" placeholder="Reference, employee ID or name" class="form-control" aria-label="Search takeovers">
                <x-ui.select name="reason" :options="App\Enums\TakeoverReason::options()" :selected="$filters['reason'] ?? null" placeholder="Any reason" aria-label="Reason" />
                <input type="date" name="from" value="{{ $filters['from'] ?? '' }}" class="form-control" aria-label="From date">
                <input type="date" name="to" value="{{ $filters['to'] ?? '' }}" class="form-control" aria-label="To date">
                <x-ui.button type="submit" variant="secondary" icon="filter">Filter</x-ui.button>
            </form>
        </x-slot:toolbar>
        <thead><tr><th>Reference</th><th>Employee</th><th>Date</th><th>Reason</th><th class="text-right">Items</th><th>Taken over by</th><th class="w-20 text-center">Action</th></tr></thead>
        <tbody class="divide-y divide-slate-100">
            @forelse ($takeovers as $t)
                <tr>
                    <td><a href="{{ route('takeovers.show', $t) }}" class="font-mono text-[13px] font-semibold text-brand-700 hover:underline">{{ $t->reference_no }}</a></td>
                    <td>{{ $t->employee->name }}<span class="block text-xs text-slate-500">{{ $t->employee->employee_code }}</span></td>
                    <td class="text-[13px] whitespace-nowrap">{{ $t->takeover_date->format('d M Y') }}</td>
                    <td><x-ui.badge>{{ $t->reason->label() }}</x-ui.badge></td>
                    <td class="text-right num">{{ $t->items_count }}</td>
                    <td class="text-[13px]">{{ $t->takenOverBy->name }}</td>
                    <td class="text-center">
                        <x-ui.row-actions :label="'Actions for '.$t->reference_no">
                            <x-ui.menu-item :href="route('takeovers.show', $t)" icon="eye">View</x-ui.menu-item>
                            <x-ui.menu-item :href="route('takeovers.print', $t)" icon="copy" target="_blank">Print form</x-ui.menu-item>
                            @can('view', $t->employee)
                                <x-ui.menu-item :href="route('employees.show', $t->employee)" icon="user">View employee</x-ui.menu-item>
                            @endcan
                        </x-ui.row-actions>
                    </td>
                </tr>
            @empty
                <tr><td colspan="7">
                    <x-ui.empty-state icon="arrow-down" title="No takeovers found" description="Record a takeover when an employee returns equipment.">
                        @if ($canCreate)<x-ui.button size="sm" icon="plus" :href="route('takeovers.create')" @click.prevent="$dispatch('open-takeover-modal', {})">New takeover</x-ui.button>@endif
                    </x-ui.empty-state>
                </td></tr>
            @endforelse
        </tbody>
    </x-ui.table>

    @if ($canCreate)
        @php
            $config = [
                'holdingsUrl' => route('takeovers.holdings', ['employee' => '__ID__']),
                'storeUrl' => route('takeovers.store'),
                'lookupScope' => 'takeover-modal',
            ];
        @endphp
        <div x-data="transactionModal(@js(['loadEvent' => 'takeover-load', 'createTitle' => 'New takeover', 'autoOpen' => $autoOpen]))"
             @open-takeover-modal.window="show($event.detail)">
            <x-ui.dialog size="max-w-6xl" icon="arrow-down" labelledby="takeover-modal-title">
                <x-slot:title><span x-text="title">New takeover</span></x-slot:title>
                <x-slot:subtitle>Record equipment returned by an employee. Device statuses update when you complete it.</x-slot:subtitle>
                @include('transactions.takeovers._form', [
                    'config' => $config,
                    'employee' => null,
                    'lookupScope' => 'takeover-modal',
                    'inModal' => true,
                    'cancelUrl' => null,
                ])
            </x-ui.dialog>
        </div>
    @endif
</x-layouts.app>
