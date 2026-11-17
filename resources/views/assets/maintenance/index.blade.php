@php
    $tabs = ['open' => 'Open', 'closed' => 'Closed'];
    $tone = fn ($s) => match ($s->value) { 'open', 'in_progress' => 'amber', 'completed' => 'green', 'unrepairable' => 'red', default => 'slate' };
@endphp
<x-layouts.app title="Maintenance" :breadcrumbs="['Asset management' => null, 'Maintenance' => null]">
    <x-ui.page-header title="Maintenance" description="Devices sent for repair, and what happened to them.">
        @can('create', App\Models\DeviceMaintenance::class)
            <x-ui.button :href="route('maintenance.create')" icon="wrench" @click.prevent="$dispatch('open-maintenance-modal', { mode: 'create' })">Send device for maintenance</x-ui.button>
        @endcan
    </x-ui.page-header>

    <div class="mb-4 flex gap-1 border-b border-slate-200" role="tablist">
        @foreach ($tabs as $key => $label)
            <a href="{{ route('maintenance.index', ['status' => $key]) }}" role="tab" @if ($status === $key) aria-selected="true" @endif
               @class(['-mb-px border-b-2 px-4 py-2 text-sm font-medium',
                       'border-ink-900 text-ink-900' => $status === $key,
                       'border-transparent text-slate-500 hover:text-slate-800' => $status !== $key])>{{ $label }}</a>
        @endforeach
    </div>

    <x-ui.table :paginator="$records">
        <x-slot:toolbar>
            <form method="GET" class="flex max-w-md gap-2">
                <input type="hidden" name="status" value="{{ $status }}">
                <input type="search" name="search" value="{{ $filters['search'] ?? '' }}" maxlength="100" placeholder="Reference, asset ID or serial" class="form-control" aria-label="Search maintenance">
                <x-ui.button type="submit" variant="secondary" icon="search">Search</x-ui.button>
            </form>
        </x-slot:toolbar>
        <thead><tr><th>Reference</th><th>Device</th><th>Issue</th><th>Vendor</th><th>Sent</th><th>Expected back</th><th>Status</th><th class="w-20 text-center">Action</th></tr></thead>
        <tbody class="divide-y divide-slate-100">
            @forelse ($records as $r)
                @php $overdue = $r->expected_return_at && $r->expected_return_at->isPast() && in_array($r->status->value, ['open', 'in_progress']); @endphp
                <tr>
                    <td><a href="{{ route('maintenance.show', $r) }}" class="font-mono text-[13px] font-semibold text-brand-700 hover:underline">{{ $r->reference_no }}</a></td>
                    <td><span class="font-mono text-xs">{{ $r->device->asset_code }}</span><span class="block text-xs text-slate-500">{{ $r->device->name }}</span></td>
                    <td class="max-w-xs truncate text-[13px]" title="{{ $r->issue }}">{{ $r->issue }}</td>
                    <td class="text-[13px]">{{ $r->supplier?->name ?? 'In-house' }}</td>
                    <td class="text-xs whitespace-nowrap">{{ $r->sent_at?->format('d M Y') ?? '—' }}</td>
                    <td class="text-xs whitespace-nowrap {{ $overdue ? 'font-semibold text-red-600' : '' }}">{{ $r->expected_return_at?->format('d M Y') ?? '—' }}{{ $overdue ? ' (overdue)' : '' }}</td>
                    <td><x-ui.badge :tone="$tone($r->status)">{{ $r->status->label() }}</x-ui.badge></td>
                    <td class="text-center">
                        <x-ui.row-actions :label="'Actions for '.$r->reference_no">
                            <x-ui.menu-item :href="route('maintenance.show', $r)" icon="eye">View</x-ui.menu-item>
                            @can('update', $r)
                                <x-ui.menu-item :href="route('maintenance.show', $r)" icon="pencil"
                                                @click.prevent="$dispatch('open-maintenance-modal', { mode: 'edit', url: '{{ route('maintenance.edit', $r) }}' })">Edit details</x-ui.menu-item>
                                <x-ui.menu-item :href="route('maintenance.show', $r)" icon="check">Close / record outcome</x-ui.menu-item>
                            @endcan
                            @can('view', $r->device)
                                <div class="my-1 border-t border-slate-100"></div>
                                <x-ui.menu-item :href="route('devices.show', $r->device)" icon="cpu">View device</x-ui.menu-item>
                            @endcan
                        </x-ui.row-actions>
                    </td>
                </tr>
            @empty
                <tr><td colspan="8"><x-ui.empty-state icon="wrench" :title="$status === 'open' ? 'No devices in repair' : 'No closed maintenance yet'" /></td></tr>
            @endforelse
        </tbody>
    </x-ui.table>

    @include('assets.maintenance._modal')
</x-layouts.app>
