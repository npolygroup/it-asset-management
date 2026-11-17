@php
    $sections = [
        'Identification' => [
            'Category' => $device->category->name,
            'Brand' => $device->brand?->name,
            'Model' => $device->model,
            'Serial number' => $device->serial_number,
            'Asset tag' => $device->asset_tag,
        ],
        'Specifications' => $device->category->has_specs ? [
            'Processor' => $device->processor,
            'RAM' => $device->ram,
            'Storage' => $device->storage,
            'Operating system' => $device->operating_system,
            'MAC address' => $device->mac_address,
        ] : null,
        'Purchase & warranty' => [
            'Supplier' => $device->supplier?->name,
            'Invoice number' => $device->invoice_no,
            'Purchase date' => $device->purchase_date?->format('d M Y'),
            'Purchase price' => $device->purchase_price !== null ? number_format((float) $device->purchase_price, 2) : null,
            'Warranty' => $device->warranty_start || $device->warranty_end
                ? trim(($device->warranty_start?->format('d M Y') ?? '?').' to '.($device->warranty_end?->format('d M Y') ?? '?'))
                : null,
        ],
        'Location' => [
            'Organization' => $device->unit->organization->name,
            'Unit' => $device->unit->name,
            'Department' => $device->department?->name,
            'Location' => $device->location,
            'Condition' => $device->condition->label(),
        ],
    ];
    $eventDot = fn ($e) => match ($e->value) {
        'registered' => 'bg-ink-700', 'handed_over' => 'bg-signal-assigned', 'taken_over' => 'bg-signal-available',
        'maintenance_opened', 'maintenance_closed' => 'bg-signal-maintenance',
        'lost', 'disposed' => 'bg-signal-damaged', 'retired' => 'bg-signal-retired', default => 'bg-ink-300',
    };
    $warrantyLeft = $device->warranty_end ? (int) now()->startOfDay()->diffInDays($device->warranty_end, false) : null;
    $canMaintain = auth()->user()->can('create', App\Models\DeviceMaintenance::class)
        && in_array($device->status, [App\Enums\DeviceStatus::Available, App\Enums\DeviceStatus::Damaged], true);
@endphp
<x-layouts.app :title="$device->asset_code" :breadcrumbs="['Devices' => route('devices.index'), $device->asset_code => null]">
    <div x-data="{ statusModal: @js($errors->hasAny(['status', 'reason']) || (request('status') && $statusTargets)) }">
        <div class="grid gap-6 lg:grid-cols-[19rem_1fr]">
            {{-- Left: the asset tag and actions --}}
            <div class="space-y-4 lg:sticky lg:top-20 lg:self-start">
                <div class="overflow-hidden rounded-lg border-2 border-ink-900 bg-white">
                    <div class="flex items-center justify-between bg-ink-900 px-4 py-2 text-white">
                        <span class="text-xs font-medium">{{ $device->unit->organization->short_name ?: $device->unit->organization->name }}</span>
                        <span class="text-[11px] text-ink-300">IT asset</span>
                    </div>
                    <div class="px-4 pt-3 pb-4">
                        <p class="font-mono text-[1.35rem] leading-tight font-bold tracking-tight text-ink-900">{{ $device->asset_code }}</p>
                        <p class="mt-1 text-sm text-slate-700">{{ $device->name }}</p>
                        <dl class="mt-3 grid grid-cols-2 gap-x-3 gap-y-1.5 border-t border-dashed border-slate-300 pt-3 text-xs">
                            <div><dt class="text-slate-500">Serial</dt><dd class="truncate font-mono text-slate-800">{{ $device->serial_number ?? '—' }}</dd></div>
                            <div><dt class="text-slate-500">Category</dt><dd class="truncate text-slate-800">{{ $device->category->name }}</dd></div>
                            <div><dt class="text-slate-500">Unit</dt><dd class="truncate text-slate-800">{{ $device->unit->name }}</dd></div>
                            <div><dt class="text-slate-500">Status</dt><dd><x-device-status :status="$device->status" class="mt-0.5" /></dd></div>
                        </dl>
                    </div>
                </div>

                @if ($image)
                    <a href="{{ route('attachments.show', $image) }}" target="_blank" rel="noopener" class="block overflow-hidden rounded-lg border border-slate-200 bg-white">
                        <img src="{{ route('attachments.show', $image) }}" alt="Photo of {{ $device->name }}" class="aspect-[4/3] w-full object-cover">
                    </a>
                @endif

                <div class="flex flex-col gap-2">
                    @can('update', $device)
                        <x-ui.button :href="route('devices.edit', $device)" icon="pencil" class="w-full" @click.prevent="$dispatch('open-device-modal', { mode: 'edit', url: '{{ route('devices.edit', $device) }}' })">Edit device</x-ui.button>
                    @endcan
                    @if ($statusTargets)
                        <x-ui.button variant="secondary" icon="power" class="w-full" @click="statusModal = true">Change status</x-ui.button>
                    @endif
                    @if ($canMaintain)
                        <x-ui.button variant="secondary" icon="wrench" class="w-full" :href="route('maintenance.create', ['device' => $device->id])" @click.prevent="$dispatch('open-maintenance-modal', { mode: 'create', deviceId: {{ $device->id }} })">Send for maintenance</x-ui.button>
                    @endif
                </div>

                @if ($warrantyLeft !== null)
                    <p @class(['rounded-md px-3 py-2 text-xs',
                        'bg-red-50 text-red-800' => $warrantyLeft < 0,
                        'bg-amber-50 text-amber-800' => $warrantyLeft >= 0 && $warrantyLeft <= 60,
                        'bg-ink-50 text-ink-700' => $warrantyLeft > 60])>
                        {{ $warrantyLeft < 0 ? 'Warranty expired '.abs($warrantyLeft).' days ago.' : 'Warranty ends in '.$warrantyLeft.' days ('.$device->warranty_end->format('d M Y').').' }}
                    </p>
                @endif
            </div>

            {{-- Right: details, holder, lifecycle --}}
            <div class="min-w-0 space-y-6">
                @if ($device->currentEmployee)
                    <div class="flex flex-wrap items-center justify-between gap-3 rounded-lg border border-brand-200 bg-brand-50 px-5 py-4">
                        <div class="flex items-center gap-3">
                            <span class="flex size-10 items-center justify-center rounded-full bg-white text-brand-700"><x-icon name="user" /></span>
                            <div>
                                <p class="text-xs text-brand-800">Currently held by</p>
                                <p class="font-semibold text-ink-900">{{ $device->currentEmployee->name }} <span class="font-normal text-slate-600">({{ $device->currentEmployee->employee_code }})</span></p>
                            </div>
                        </div>
                        @can('view', $device->currentEmployee)
                            <x-ui.button size="sm" variant="secondary" :href="route('employees.show', $device->currentEmployee)">View employee</x-ui.button>
                        @endcan
                    </div>
                @endif

                <x-ui.card title="Details">
                    <div class="grid gap-x-10 gap-y-6 md:grid-cols-2">
                        @foreach (array_filter($sections) as $heading => $rows)
                            <div>
                                <h3 class="mb-2 text-[13px] font-semibold text-ink-700">{{ $heading }}</h3>
                                <dl class="space-y-1.5 text-sm">
                                    @foreach ($rows as $label => $value)
                                        <div class="flex justify-between gap-4 border-b border-slate-100 pb-1.5 last:border-0">
                                            <dt class="text-slate-500">{{ $label }}</dt>
                                            <dd class="text-right text-slate-800">{{ $value ?: '—' }}</dd>
                                        </div>
                                    @endforeach
                                </dl>
                            </div>
                        @endforeach
                    </div>
                    @if ($device->remarks)
                        <p class="mt-5 rounded-md bg-slate-50 px-3 py-2 text-sm text-slate-700">{{ $device->remarks }}</p>
                    @endif
                </x-ui.card>

                <x-ui.card title="Lifecycle" description="Every event since registration. Entries cannot be edited or deleted.">
                    <ol>
                        @foreach ($device->histories as $h)
                            <li class="relative flex gap-4 pb-5 last:pb-0">
                                @unless ($loop->last)<span class="absolute top-3 left-[5px] h-full w-px bg-slate-200" aria-hidden="true"></span>@endunless
                                <span class="relative mt-1.5 size-[11px] shrink-0 rounded-full ring-4 ring-white {{ $eventDot($h->event) }}"></span>
                                <div class="min-w-0 flex-1">
                                    <div class="flex flex-wrap items-baseline justify-between gap-x-4">
                                        <p class="text-sm font-medium text-ink-900">{{ $h->event->label() }}</p>
                                        <time class="text-xs text-slate-500" datetime="{{ $h->occurred_at->toIso8601String() }}">{{ $h->occurred_at->format('d M Y, H:i') }}</time>
                                    </div>
                                    <p class="text-sm text-slate-600">{{ $h->description }}</p>
                                    <p class="mt-0.5 text-xs text-slate-400">
                                        {{ $h->performer?->name ?? 'System' }}@if ($h->employee), for {{ $h->employee->name }}@endif
                                        @if ($h->from_status && $h->to_status), {{ $h->from_status->label() }} to {{ $h->to_status->label() }}@endif
                                    </p>
                                </div>
                            </li>
                        @endforeach
                    </ol>
                </x-ui.card>

                <x-ui.card title="Assignment history" :padding="false" data-search-scope>
                    <x-slot:actions><x-ui.table-search class="sm:w-60" /></x-slot:actions>
                    @if ($device->assignments->isEmpty())
                        <x-ui.empty-state icon="user" title="Never assigned" description="Handovers of this device will be listed here." />
                    @else
                        <div class="table-scroll overflow-auto">
                            <table class="data-table">
                                <thead><tr><th>Employee</th><th>Handed over</th><th>Handover ref.</th><th>Returned</th><th>Takeover ref.</th></tr></thead>
                                <tbody class="divide-y divide-slate-100">
                                    @foreach ($device->assignments as $a)
                                        <tr>
                                            <td>{{ $a->employee->name }} <span class="text-xs text-slate-500">({{ $a->employee->employee_code }})</span></td>
                                            <td class="text-xs">{{ $a->assigned_at->format('d M Y') }}</td>
                                            <td class="font-mono text-xs">{{ $a->handover->reference_no }}</td>
                                            <td class="text-xs">{{ $a->returned_at?->format('d M Y') ?? 'Still assigned' }}</td>
                                            <td class="font-mono text-xs">{{ $a->takeoverItem?->takeover->reference_no ?? '—' }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                </x-ui.card>

                <div class="grid gap-6 xl:grid-cols-2">
                    <x-ui.card title="Maintenance" :padding="false">
                        @if ($device->maintenances->isEmpty())
                            <x-ui.empty-state icon="wrench" title="No maintenance records" />
                        @else
                            <ul class="divide-y divide-slate-100">
                                @foreach ($device->maintenances as $m)
                                    <li class="flex items-center justify-between gap-3 px-5 py-3 text-sm">
                                        <a href="{{ route('maintenance.show', $m) }}" class="min-w-0">
                                            <span class="font-mono text-xs font-semibold text-brand-700">{{ $m->reference_no }}</span>
                                            <span class="block truncate text-slate-600">{{ Str::limit($m->issue, 60) }}</span>
                                        </a>
                                        <x-ui.badge :tone="in_array($m->status->value, ['open', 'in_progress']) ? 'amber' : ($m->status->value === 'completed' ? 'green' : 'slate')">{{ $m->status->label() }}</x-ui.badge>
                                    </li>
                                @endforeach
                            </ul>
                        @endif
                    </x-ui.card>

                    <x-ui.card title="Files" :padding="false">
                        @if ($device->attachments->isEmpty())
                            <x-ui.empty-state icon="copy" title="No files" description="Add a photo or invoice from Edit device." />
                        @else
                            <ul class="divide-y divide-slate-100">
                                @foreach ($device->attachments as $file)
                                    <li class="flex items-center justify-between gap-3 px-5 py-3 text-sm">
                                        <a href="{{ route('attachments.show', $file) }}" target="_blank" rel="noopener" class="min-w-0">
                                            <span class="block truncate font-medium text-brand-700 hover:underline">{{ $file->original_name }}</span>
                                            <span class="text-xs text-slate-500">{{ $file->category->label() }}, {{ $file->size_bytes >= 1048576 ? round($file->size_bytes / 1048576, 1).' MB' : max(1, round($file->size_bytes / 1024)).' KB' }}, {{ $file->created_at->format('d M Y') }}</span>
                                        </a>
                                        @can('update', $device)
                                            <x-ui.confirm-form :action="route('attachments.destroy', $file)" method="DELETE" variant="ghost" size="sm" icon="trash"
                                                               title="Remove file?" confirmLabel="Remove" :message="'Remove '.$file->original_name.'?'"><span class="sr-only">Remove</span></x-ui.confirm-form>
                                        @endcan
                                    </li>
                                @endforeach
                            </ul>
                        @endif
                    </x-ui.card>
                </div>

                @can('delete', $device)
                    @unless ($device->hasTransactionHistory())
                        <div class="flex justify-end">
                            <x-ui.confirm-form :action="route('devices.destroy', $device)" method="DELETE" variant="ghost" icon="trash"
                                               class="text-red-600 hover:bg-red-50 hover:text-red-700" title="Delete device?" confirmLabel="Delete device"
                                               message="Only devices registered by mistake should be deleted. The lifecycle record is kept.">Delete device</x-ui.confirm-form>
                        </div>
                    @endunless
                @endcan
            </div>
        </div>

        {{-- Change status modal --}}
        @if ($statusTargets)
            <div x-cloak x-show="statusModal" class="fixed inset-0 z-50 flex items-center justify-center p-4" role="dialog" aria-modal="true" aria-labelledby="status-title"
                 @keydown.escape.window="statusModal = false">
                <div class="absolute inset-0 bg-slate-900/50" @click="statusModal = false"></div>
                <form method="POST" action="{{ route('devices.status', $device) }}" class="relative w-full max-w-md rounded-lg bg-white shadow-xl">
                    @csrf
                    @method('PATCH')
                    <div class="border-b border-slate-200 px-6 py-4">
                        <h3 id="status-title" class="text-base font-semibold text-ink-900">Change status of {{ $device->asset_code }}</h3>
                        <p class="text-xs text-slate-500">Currently {{ strtolower($device->status->label()) }}. Handovers, takeovers and maintenance change status on their own.</p>
                    </div>
                    <div class="space-y-4 px-6 py-5">
                        <fieldset>
                            <legend class="form-label">New status</legend>
                            <div class="grid gap-2">
                                @foreach ($statusTargets as $t)
                                    <label class="flex cursor-pointer items-center gap-3 rounded-md border border-slate-200 px-3 py-2 has-checked:border-brand-500 has-checked:bg-brand-50/50">
                                        <input type="radio" name="status" value="{{ $t->value }}" required @checked(old('status') === $t->value) class="accent-brand-700">
                                        <x-device-status :status="$t" />
                                    </label>
                                @endforeach
                            </div>
                            @error('status')<p class="form-error">{{ $message }}</p>@enderror
                        </fieldset>
                        <x-ui.input name="reason" label="Reason" required maxlength="200" placeholder="e.g. Screen cracked, reported by user" />
                    </div>
                    <div class="flex justify-end gap-2 border-t border-slate-200 px-6 py-4">
                        <x-ui.button variant="secondary" @click="statusModal = false">Cancel</x-ui.button>
                        <x-ui.button type="submit" icon="check">Save status</x-ui.button>
                    </div>
                </form>
            </div>
        @endif
    </div>
    @include('assets.devices._modal')
    @include('assets.maintenance._modal')
</x-layouts.app>
