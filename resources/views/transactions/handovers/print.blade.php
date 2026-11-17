@php
    $s = $handover->employee_snapshot;
    $date = fn ($d) => $d ? \Illuminate\Support\Carbon::parse($d)->format('d-M-Y') : '';
    $rows = $handover->items->values();
    $padTo = max(10, $rows->count());
@endphp
<x-print-shell
    :document-title="$handover->reference_no.' - IT Device Hand Over Form'"
    document-heading="IT Device Hand Over Form"
    :organization="$handover->organization"
    :back-url="route('handovers.show', $handover)"
    :watermark="$handover->status->value === 'draft' ? 'DRAFT' : ($handover->status->value === 'cancelled' ? 'CANCELLED' : null)">

    <div class="meta">
        <span><strong>Ref. No:</strong> {{ $handover->reference_no }}</span>
        <span><strong>Handover Date:</strong> {{ $handover->handover_date->format('d-M-Y') }}</span>
    </div>

    <table class="info">
        <tr><td class="k">Name:</td><td class="v">{{ $s['name'] ?? '' }}</td><td class="k">Department:</td><td class="v">{{ $s['department'] ?? '' }}</td></tr>
        <tr><td class="k">Designation:</td><td class="v">{{ $s['designation'] ?? '' }}</td><td class="k">Employee ID:</td><td class="v">{{ $s['employee_code'] ?? '' }}</td></tr>
        <tr><td class="k">Date of Joining :</td><td class="v">{{ $date($s['joining_date'] ?? null) }}</td><td class="k">End of Date:</td><td class="v">{{ $date($s['end_date'] ?? null) }}</td></tr>
        <tr><td class="k">Email Address:</td><td class="v">{{ $s['email'] ?? '' }}</td><td class="k">Phone Number:</td><td class="v">{{ $s['mobile'] ?? '' }}</td></tr>
        <tr><td class="k">PABX:</td><td class="v">{{ $s['pabx'] ?? '' }}</td><td class="k">Floor:</td><td class="v">{{ $s['floor'] ?? '' }}</td></tr>
        <tr><td class="k">IP Address:</td><td colspan="3">{{ $s['ip_address'] ?? '' }}</td></tr>
    </table>

    <table class="items">
        <thead><tr><th class="sl">Sl no</th><th class="name">Name Of Item</th><th>Product Description</th><th style="width:17%">Model name</th><th class="qty">Quantity in Pcs</th><th style="width:17%">Remarks</th></tr></thead>
        <tbody>
            @for ($i = 0; $i < $padTo; $i++)
                @php $item = $rows->get($i); @endphp
                <tr>
                    <td class="sl">{{ $i + 1 }}</td>
                    <td class="name">{{ $item?->category->name }}</td>
                    <td>
                        @if ($item)
                            {{ $item->description ?: $item->device?->name }}
                            @if ($item->device)<br><span class="small">Asset ID {{ $item->device->asset_code }}@if ($item->serial_number), S/N {{ $item->serial_number }}@endif</span>@endif
                            @php $acc = collect((array) $item->accessories)->keys()->map(fn ($id) => $accessoryNames[$id] ?? null)->filter(); @endphp
                            @if ($acc->isNotEmpty())<br><span class="small">With {{ $acc->implode(', ') }}</span>@endif
                        @endif
                    </td>
                    <td>{{ $item?->model_name }}</td>
                    <td class="qty">{{ $item?->quantity }}</td>
                    <td>{{ $item?->remarks }}</td>
                </tr>
            @endfor
        </tbody>
    </table>

    @if ($handover->remarks)
        <p class="remarks-box"><strong>Remarks:</strong> {{ $handover->remarks }}</p>
    @endif

    <div class="sign">
        <div>Handed over by:<p class="who">{{ $handover->handedOverBy->name }}</p></div>
        <div>Received by:<p class="who">{{ $s['name'] ?? '' }}</p></div>
    </div>
</x-print-shell>
