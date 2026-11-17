<x-layouts.app title="Activity Logs" :breadcrumbs="['Administration' => null, 'Activity Logs' => null]">
    <x-ui.page-header title="Activity Logs" description="Audit trail of administrative and transaction actions." />

    <x-ui.table :paginator="$logs">
        <x-slot:toolbar>
            <form method="GET" class="grid gap-3 sm:grid-cols-2 lg:grid-cols-[2fr_1fr_1fr_1fr_auto]">
                <input type="search" name="search" value="{{ $filters['search'] ?? '' }}" maxlength="100" placeholder="Search description"
                       class="form-control" aria-label="Search">
                <x-ui.select name="log" :options="$logNames->mapWithKeys(fn ($n) => [$n => ucfirst($n)])" :selected="$filters['log'] ?? null" placeholder="All logs" aria-label="Log" />
                <input type="date" name="from" value="{{ $filters['from'] ?? '' }}" class="form-control" aria-label="From date">
                <input type="date" name="to" value="{{ $filters['to'] ?? '' }}" class="form-control" aria-label="To date">
                <x-ui.button type="submit" variant="secondary" icon="filter">Filter</x-ui.button>
            </form>
        </x-slot:toolbar>

        <thead><tr><th>When</th><th>User</th><th>Log</th><th>Action</th><th>IP address</th></tr></thead>
        <tbody class="divide-y divide-slate-100">
            @forelse ($logs as $log)
                <tr>
                    <td class="text-xs whitespace-nowrap text-slate-500">{{ $log->created_at->format('d M Y, H:i:s') }}</td>
                    <td class="whitespace-nowrap">{{ $log->causer?->name ?? 'System' }}</td>
                    <td><x-ui.badge>{{ $log->log_name }}</x-ui.badge></td>
                    <td>
                        <p class="text-slate-800">{{ $log->description }}</p>
                        @if ($log->properties->isNotEmpty())
                            <details class="mt-1">
                                <summary class="cursor-pointer text-xs text-brand-700">Details</summary>
                                <pre class="mt-1 max-w-xl overflow-x-auto rounded bg-slate-50 p-2 font-mono text-[11px] text-slate-600">{{ json_encode($log->properties, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) }}</pre>
                            </details>
                        @endif
                    </td>
                    <td class="font-mono text-xs">{{ $log->ip_address }}</td>
                </tr>
            @empty
                <tr><td colspan="5"><x-ui.empty-state icon="list" title="No activity found" /></td></tr>
            @endforelse
        </tbody>
    </x-ui.table>
</x-layouts.app>
