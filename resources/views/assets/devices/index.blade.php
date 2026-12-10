@php
    $total = $statusCounts->sum();
    $current = $filters['status'] ?? null;
    $chipUrl = fn ($status) => route('devices.index', array_filter(array_merge($filters, ['status' => $status])));
@endphp
<x-layouts.app title="Devices" :breadcrumbs="['Asset management' => null, 'Devices' => null]">
    <x-ui.page-header title="Devices" description="Every registered IT asset in the units you can access.">
        @can('create', App\Models\Device::class)
            <x-ui.button variant="secondary" :href="route('devices.bulk.create')" icon="copy">Bulk register</x-ui.button>
            <x-ui.button :href="route('devices.create')" icon="plus" @click.prevent="$dispatch('open-device-modal', { mode: 'create' })">Register device</x-ui.button>
        @endcan
    </x-ui.page-header>

    {{-- ?open=create (dashboard shortcut) opens the register modal straight away --}}
    @if (request('open') === 'create')
        <div x-data x-init="$nextTick(() => $dispatch('open-device-modal', { mode: 'create' }))"></div>
    @endif

    {{-- Status chips double as the status filter --}}
    <div class="mb-4 flex flex-wrap gap-2" role="navigation" aria-label="Filter by status">
        <a href="{{ $chipUrl(null) }}" @class([
            'rounded-full border px-3 py-1 text-[13px] font-medium transition-colors',
            'border-ink-900 bg-ink-900 text-white' => ! $current,
            'border-slate-300 bg-white text-slate-700 hover:border-slate-400' => $current,
        ])>All <span class="num opacity-70">{{ $total }}</span></a>
        @foreach (App\Enums\DeviceStatus::cases() as $s)
            @php $n = (int) ($statusCounts[$s->value] ?? 0); @endphp
            @continue($n === 0 && $current !== $s->value)
            <a href="{{ $chipUrl($s->value) }}" @class([
                'inline-flex items-center gap-1.5 rounded-full border px-3 py-1 text-[13px] font-medium transition-colors',
                'border-ink-900 bg-ink-900 text-white' => $current === $s->value,
                'border-slate-300 bg-white text-slate-700 hover:border-slate-400' => $current !== $s->value,
            ])>{{ $s->label() }} <span class="num opacity-70">{{ $n }}</span></a>
        @endforeach
    </div>

    <x-ui.table :paginator="$devices">
        <x-slot:toolbar>
            <form method="GET" class="grid gap-3 sm:grid-cols-2 lg:grid-cols-[2fr_1fr_1fr_1fr_auto]">
                @if ($current)<input type="hidden" name="status" value="{{ $current }}">@endif
                <div class="relative">
                    <x-icon name="search" class="pointer-events-none absolute top-2.5 left-3 size-4 text-slate-400" />
                    <input type="search" name="search" value="{{ $filters['search'] ?? '' }}" maxlength="100"
                           placeholder="Asset ID, serial, tag, name or model" class="form-control pl-9" aria-label="Search devices">
                </div>
                <x-ui.select name="category" :options="$categories" :selected="$filters['category'] ?? null" placeholder="All categories" aria-label="Category" />
                <x-ui.select name="unit" :options="$units" :selected="$filters['unit'] ?? null" placeholder="All units" aria-label="Unit" />
                <x-ui.select name="warranty" :options="['expiring' => 'Warranty ends in 60 days', 'expired' => 'Warranty expired']" :selected="$filters['warranty'] ?? null" placeholder="Any warranty" aria-label="Warranty" />
                <div class="flex gap-2">
                    <x-ui.button type="submit" variant="secondary" icon="filter">Filter</x-ui.button>
                    @if (array_filter($filters))
                        <x-ui.button variant="ghost" :href="route('devices.index')">Reset</x-ui.button>
                    @endif
                </div>
            </form>
        </x-slot:toolbar>

        <thead><tr><th>Asset</th><th>Category</th><th>Serial number</th><th>Unit</th><th>Held by</th><th>Status</th><th>Warranty</th><th class="w-20 text-center">Action</th></tr></thead>
        <tbody class="divide-y divide-slate-100">
            @forelse ($devices as $device)
                <tr>
                    <td>
                        <a href="{{ route('devices.show', $device) }}" class="font-mono text-[13px] font-semibold text-brand-700 hover:underline">{{ $device->asset_code }}</a>
                        <p class="text-xs text-slate-600">{{ $device->name }}@if ($device->model) <span class="text-slate-400">({{ $device->model }})</span>@endif</p>
                    </td>
                    <td class="text-[13px]">{{ $device->category->name }}</td>
                    <td class="font-mono text-xs text-slate-600">{{ $device->serial_number ?? '—' }}</td>
                    <td class="text-[13px]">{{ $device->unit->name }}</td>
                    <td class="text-[13px]">
                        @if ($device->currentEmployee)
                            {{ $device->currentEmployee->name }}<span class="block text-xs text-slate-500">{{ $device->currentEmployee->employee_code }}</span>
                        @else
                            <span class="text-slate-400">—</span>
                        @endif
                    </td>
                    <td><x-device-status :status="$device->status" /></td>
                    <td class="text-xs whitespace-nowrap">
                        @if ($device->warranty_end)
                            <span @class(['text-red-600' => $device->warranty_end->isPast(), 'text-amber-700' => ! $device->warranty_end->isPast() && now()->diffInDays($device->warranty_end) <= 60, 'text-slate-600'])>
                                {{ $device->warranty_end->format('d M Y') }}
                            </span>
                        @else
                            <span class="text-slate-400">—</span>
                        @endif
                    </td>
                    <td class="text-center">
                        <x-ui.row-actions :label="'Actions for '.$device->asset_code">
                            <x-ui.menu-item :href="route('devices.show', $device)" icon="eye">View</x-ui.menu-item>
                            @can('update', $device)
                                <x-ui.menu-item :href="route('devices.edit', $device)" icon="pencil"
                                                @click.prevent="$dispatch('open-device-modal', { mode: 'edit', url: '{{ route('devices.edit', $device) }}' })">Edit</x-ui.menu-item>
                            @endcan
                            @if ($maintenanceModal && in_array($device->status->value, ['available', 'damaged'], true))
                                <x-ui.menu-item icon="wrench"
                                                @click="$dispatch('open-maintenance-modal', { mode: 'create', deviceId: {{ $device->id }} })">Send for maintenance</x-ui.menu-item>
                            @endif
                            @if (\App\Policies\DevicePolicy::targetsFor(auth()->user(), $device))
                                <x-ui.menu-item :href="route('devices.show', [$device, 'status' => 1])" icon="power">Change status</x-ui.menu-item>
                            @endif
                        </x-ui.row-actions>
                    </td>
                </tr>
            @empty
                <tr><td colspan="8">
                    <x-ui.empty-state icon="cpu" title="{{ array_filter($filters) ? 'No devices match these filters' : 'No devices registered yet' }}"
                                      description="{{ array_filter($filters) ? 'Change or reset the filters.' : 'Register laptops, PCs, monitors and other equipment to start tracking them.' }}">
                        @if (! array_filter($filters))
                            @can('create', App\Models\Device::class)
                                <x-ui.button :href="route('devices.create')" icon="plus" size="sm" @click.prevent="$dispatch('open-device-modal', { mode: 'create' })">Register device</x-ui.button>
                            @endcan
                        @endif
                    </x-ui.empty-state>
                </td></tr>
            @endforelse
        </tbody>
    </x-ui.table>

    @include('assets.devices._modal')
    @include('assets.maintenance._modal')
</x-layouts.app>
