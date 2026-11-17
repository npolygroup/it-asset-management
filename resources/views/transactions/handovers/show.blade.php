@php
    $snap = $handover->employee_snapshot;
    $tone = match ($handover->status->value) { 'completed' => 'green', 'draft' => 'amber', default => 'slate' };
    $isDraft = $handover->status->value === 'draft';
@endphp
<x-layouts.app :title="$handover->reference_no" :breadcrumbs="['Handover' => route('handovers.index'), $handover->reference_no => null]">
    <x-ui.page-header :title="'Handover '.$handover->reference_no"
                      :description="$handover->handover_date->format('d M Y').', by '.$handover->handedOverBy->name">
        <x-ui.badge :tone="$tone" class="text-xs">{{ $handover->status->label() }}</x-ui.badge>
        <x-ui.button variant="secondary" icon="copy" :href="route('handovers.print', $handover)" target="_blank">Print form</x-ui.button>
        @can('update', $handover)
            <x-ui.confirm-form :action="route('handovers.cancel', $handover)" title="Cancel this draft?" confirmLabel="Cancel draft"
                               message="The draft is kept for the record but can no longer be completed." icon="x">Cancel draft</x-ui.confirm-form>
            <x-ui.button variant="secondary" icon="pencil" :href="route('handovers.edit', $handover)">Edit draft</x-ui.button>
            <x-ui.confirm-form :action="route('handovers.complete', $handover)" variant="primary" tone="brand" icon="check"
                               title="Complete this handover?" confirmLabel="Complete handover"
                               :message="'The items will be assigned to '.$snap['name'].'. Use a takeover to return them later.'">Complete handover</x-ui.confirm-form>
        @endcan
    </x-ui.page-header>

    @if ($isDraft)
        <x-ui.alert type="warning" class="mb-6">This is a draft. Nothing has been assigned yet; device availability is checked again when you complete it.</x-ui.alert>
    @endif

    <div class="grid gap-6 lg:grid-cols-[1fr_20rem]">
        <div class="min-w-0 space-y-6">
            <x-ui.card title="Employee">
                <dl class="grid gap-x-8 gap-y-3 text-sm sm:grid-cols-3">
                    @foreach (['Name' => 'name', 'Employee ID' => 'employee_code', 'Designation' => 'designation', 'Department' => 'department',
                               'Unit' => 'unit', 'Email address' => 'email', 'Phone number' => 'mobile', 'PABX' => 'pabx', 'Floor' => 'floor', 'IP address' => 'ip_address'] as $label => $key)
                        <div><dt class="text-xs text-slate-500">{{ $label }}</dt><dd class="text-slate-800">{{ $snap[$key] ?? '' ?: '—' }}</dd></div>
                    @endforeach
                </dl>
            </x-ui.card>

            <x-ui.card title="Items" :padding="false" data-search-scope>
                <x-slot:actions><x-ui.table-search class="sm:w-60" /></x-slot:actions>
                <div class="table-scroll overflow-auto">
                    <table class="data-table">
                        <thead><tr><th class="w-10">Sl</th><th>Item</th><th>Description</th><th>Model</th><th class="text-right">Qty</th><th>Remarks</th>@unless ($isDraft)<th>Now</th>@endunless</tr></thead>
                        <tbody class="divide-y divide-slate-100">
                            @foreach ($handover->items as $item)
                                @php $acc = collect((array) $item->accessories)->keys()->map(fn ($id) => $accessoryNames[$id] ?? null)->filter(); @endphp
                                <tr>
                                    <td class="text-slate-500 num">{{ $item->line_no }}</td>
                                    <td>
                                        <p class="font-medium text-ink-900">{{ $item->category->name }}</p>
                                        @if ($item->device)<a href="{{ route('devices.show', $item->device) }}" class="font-mono text-xs text-brand-700 hover:underline">{{ $item->device->asset_code }}</a>@endif
                                    </td>
                                    <td class="text-[13px]">{{ $item->description ?: $item->device?->name }}
                                        @if ($item->serial_number)<span class="block text-xs text-slate-500">Serial {{ $item->serial_number }}</span>@endif
                                        @if ($acc->isNotEmpty())<span class="block text-xs text-slate-500">With {{ $acc->implode(', ') }}</span>@endif
                                    </td>
                                    <td class="text-[13px]">{{ $item->model_name ?? '—' }}</td>
                                    <td class="text-right num">{{ $item->quantity }}</td>
                                    <td class="text-[13px]">{{ $item->remarks }}</td>
                                    @unless ($isDraft)
                                        <td class="text-xs">
                                            @if ($item->assignment?->takeoverItem)
                                                Returned <a href="{{ route('takeovers.show', $item->assignment->takeoverItem->takeover) }}" class="font-mono text-brand-700 hover:underline">{{ $item->assignment->takeoverItem->takeover->reference_no }}</a>
                                            @elseif ($item->assignment)
                                                <x-ui.badge tone="brand">With employee</x-ui.badge>
                                            @endif
                                        </td>
                                    @endunless
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </x-ui.card>

            @if ($handover->remarks)
                <x-ui.card title="Remarks"><p class="text-sm whitespace-pre-line text-slate-700">{{ $handover->remarks }}</p></x-ui.card>
            @endif
        </div>

        <div class="space-y-6">
            <x-ui.card title="Signed copy" description="Print the form, get it signed, then upload the scan here (optional).">
                @if ($handover->attachments->isNotEmpty())
                    <ul class="mb-4 space-y-2 text-sm">
                        @foreach ($handover->attachments as $file)
                            <li><a href="{{ route('attachments.show', $file) }}" target="_blank" rel="noopener" class="text-brand-700 hover:underline">{{ $file->original_name }}</a>
                                <span class="block text-xs text-slate-500">{{ $file->created_at->format('d M Y, H:i') }}</span></li>
                        @endforeach
                    </ul>
                @endif
                @can('attach', $handover)
                    <form method="POST" action="{{ route('handovers.attach', $handover) }}" enctype="multipart/form-data" class="space-y-3">
                        @csrf
                        <input type="file" name="file" required accept="application/pdf,image/jpeg,image/png"
                               class="block w-full text-sm text-slate-600 file:mr-3 file:rounded-md file:border-0 file:bg-ink-50 file:px-3 file:py-2 file:text-sm file:font-medium file:text-ink-800">
                        @error('file')<p class="form-error">{{ $message }}</p>@enderror
                        <x-ui.button type="submit" variant="secondary" size="sm" class="w-full">Upload</x-ui.button>
                    </form>
                @endcan
            </x-ui.card>

            @if (! $isDraft && $handover->employee)
                @can('create', App\Models\Takeover::class)
                    <x-ui.button variant="secondary" icon="arrow-down" class="w-full" :href="route('takeovers.create', ['employee' => $handover->employee_id])">Record takeover for this employee</x-ui.button>
                @endcan
            @endif
        </div>
    </div>
</x-layouts.app>
