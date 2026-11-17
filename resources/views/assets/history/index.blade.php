<x-layouts.app title="Asset history" :breadcrumbs="['Asset management' => null, 'Asset history' => null]">
    <x-ui.page-header title="Asset history" description="Every lifecycle event across your devices: registration, handovers, takeovers, repairs and status changes. Entries can never be edited." />

    <x-ui.table :paginator="$events">
        <x-slot:toolbar>
            <form method="GET" class="grid gap-3 sm:grid-cols-2 lg:grid-cols-[2fr_1fr_1fr_1fr_1fr_auto]">
                <input type="search" name="search" value="{{ $filters['search'] ?? '' }}" maxlength="100" placeholder="Asset ID, serial, employee ID or name" class="form-control" aria-label="Search history">
                <x-ui.select name="event" :options="$eventOptions" :selected="$filters['event'] ?? null" placeholder="All events" aria-label="Event" />
                <x-ui.select name="unit" :options="$units" :selected="$filters['unit'] ?? null" placeholder="All units" aria-label="Unit" />
                <input type="date" name="from" value="{{ $filters['from'] ?? '' }}" class="form-control" aria-label="From date">
                <input type="date" name="to" value="{{ $filters['to'] ?? '' }}" class="form-control" aria-label="To date">
                <x-ui.button type="submit" variant="secondary" icon="filter">Filter</x-ui.button>
            </form>
        </x-slot:toolbar>
        <thead><tr><th>When</th><th>Device</th><th>Event</th><th>Details</th><th>Employee</th><th>Unit</th><th>By</th></tr></thead>
        <tbody class="divide-y divide-slate-100">
            @forelse ($events as $h)
                <tr class="align-top">
                    <td class="text-xs whitespace-nowrap text-slate-600">{{ $h->occurred_at->format('d M Y, H:i') }}</td>
                    <td>
                        @if ($h->device && ! $h->device->trashed())
                            <a href="{{ route('devices.show', $h->device) }}" class="font-mono text-xs font-semibold text-brand-700 hover:underline">{{ $h->device->asset_code }}</a>
                        @else
                            <span class="font-mono text-xs text-slate-500">{{ $h->device?->asset_code }}</span>
                        @endif
                        <span class="block text-xs text-slate-500">{{ $h->device?->name }}</span>
                    </td>
                    <td class="text-[13px] font-medium whitespace-nowrap text-ink-900">{{ $h->event->label() }}</td>
                    <td class="text-[13px] text-slate-700">{{ $h->description }}
                        @if ($h->from_status && $h->to_status)<span class="block text-xs text-slate-500">{{ $h->from_status->label() }} to {{ $h->to_status->label() }}</span>@endif
                    </td>
                    <td class="text-[13px]">{{ $h->employee?->name ?? '—' }}</td>
                    <td class="text-[13px]">{{ $h->unit->name }}</td>
                    <td class="text-xs">{{ $h->performer?->name ?? 'System' }}</td>
                </tr>
            @empty
                <tr><td colspan="7"><x-ui.empty-state icon="clock" title="No events found" /></td></tr>
            @endforelse
        </tbody>
    </x-ui.table>
</x-layouts.app>
