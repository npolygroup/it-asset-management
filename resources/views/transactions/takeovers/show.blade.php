@php $snap = $takeover->employee_snapshot; @endphp
<x-layouts.app :title="$takeover->reference_no" :breadcrumbs="['Takeover' => route('takeovers.index'), $takeover->reference_no => null]">
    <x-ui.page-header :title="'Takeover '.$takeover->reference_no"
                      :description="$takeover->takeover_date->format('d M Y').', '.$takeover->reason->label().', by '.$takeover->takenOverBy->name">
        <x-ui.button variant="secondary" icon="copy" :href="route('takeovers.print', $takeover)" target="_blank">Print form</x-ui.button>
    </x-ui.page-header>

    <div class="grid gap-6 lg:grid-cols-[1fr_20rem]">
        <div class="min-w-0 space-y-6">
            <x-ui.card title="Employee">
                <dl class="grid gap-x-8 gap-y-3 text-sm sm:grid-cols-3">
                    @foreach (['Name' => 'name', 'Employee ID' => 'employee_code', 'Designation' => 'designation', 'Department' => 'department',
                               'Unit' => 'unit', 'Email address' => 'email', 'Phone number' => 'mobile', 'End date' => 'end_date'] as $label => $key)
                        <div><dt class="text-xs text-slate-500">{{ $label }}</dt><dd class="text-slate-800">{{ $snap[$key] ?? '' ?: '—' }}</dd></div>
                    @endforeach
                </dl>
            </x-ui.card>

            <x-ui.card title="Returned items" :padding="false" data-search-scope>
                <x-slot:actions><x-ui.table-search class="sm:w-60" /></x-slot:actions>
                <div class="table-scroll overflow-auto">
                    <table class="data-table">
                        <thead><tr><th>Item</th><th>Handover</th><th class="text-right">Issued</th><th class="text-right">Returned</th><th>Condition</th><th>Result</th><th>Accessories</th></tr></thead>
                        <tbody class="divide-y divide-slate-100">
                            @foreach ($takeover->items as $item)
                                @php $a = $item->assignment; @endphp
                                <tr class="align-top">
                                    <td>
                                        <p class="font-medium text-ink-900">{{ $a->category->name }}</p>
                                        @if ($item->device)<a href="{{ route('devices.show', $item->device) }}" class="font-mono text-xs text-brand-700 hover:underline">{{ $item->device->asset_code }}</a>@endif
                                        @if ($item->damage_details)<p class="mt-1 text-xs text-red-700">{{ $item->damage_details }}</p>@endif
                                        @if ($item->remarks)<p class="mt-1 text-xs text-slate-500">{{ $item->remarks }}</p>@endif
                                    </td>
                                    <td><a href="{{ route('handovers.show', $a->handover) }}" class="font-mono text-xs text-brand-700 hover:underline">{{ $a->handover->reference_no }}</a>
                                        <span class="block text-xs text-slate-500">{{ $a->assigned_at->format('d M Y') }}</span></td>
                                    <td class="text-right num">{{ $a->quantity }}</td>
                                    <td class="text-right num {{ $item->quantity_returned < $a->quantity ? 'font-semibold text-red-700' : '' }}">{{ $item->quantity_returned }}</td>
                                    <td>{{ $item->return_condition->label() }}</td>
                                    <td>@if ($item->resulting_status)<x-device-status :status="$item->resulting_status" />@else<span class="text-xs text-slate-500">{{ in_array($item->return_condition->value, ['good', 'fair']) ? 'Back to stock' : 'Written off' }}</span>@endif</td>
                                    <td class="text-xs">
                                        @foreach ($a->accessories as $acc)
                                            <span class="block {{ $acc->missing_quantity ? 'text-red-700' : 'text-slate-600' }}">{{ $acc->accessory->name }}: {{ $acc->returned_quantity }}/{{ $acc->quantity }}{{ $acc->missing_quantity ? ' (missing '.$acc->missing_quantity.')' : '' }}</span>
                                        @endforeach
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </x-ui.card>

            @if ($takeover->remarks)
                <x-ui.card title="Remarks"><p class="text-sm whitespace-pre-line text-slate-700">{{ $takeover->remarks }}</p></x-ui.card>
            @endif
        </div>

        <x-ui.card title="Signed copy" description="Upload the scanned, signed takeover form (optional)." class="self-start">
            @foreach ($takeover->attachments as $file)
                <p class="mb-2 text-sm"><a href="{{ route('attachments.show', $file) }}" target="_blank" rel="noopener" class="text-brand-700 hover:underline">{{ $file->original_name }}</a>
                    <span class="block text-xs text-slate-500">{{ $file->created_at->format('d M Y, H:i') }}</span></p>
            @endforeach
            @can('attach', $takeover)
                <form method="POST" action="{{ route('takeovers.attach', $takeover) }}" enctype="multipart/form-data" class="space-y-3">
                    @csrf
                    <input type="file" name="file" required accept="application/pdf,image/jpeg,image/png"
                           class="block w-full text-sm text-slate-600 file:mr-3 file:rounded-md file:border-0 file:bg-ink-50 file:px-3 file:py-2 file:text-sm file:font-medium file:text-ink-800">
                    @error('file')<p class="form-error">{{ $message }}</p>@enderror
                    <x-ui.button type="submit" variant="secondary" size="sm" class="w-full">Upload</x-ui.button>
                </form>
            @endcan
        </x-ui.card>
    </div>
</x-layouts.app>
