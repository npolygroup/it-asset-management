@php
    $s = $takeover->employee_snapshot;
    $date = fn ($d) => $d ? \Illuminate\Support\Carbon::parse($d)->format('d-M-Y') : '';
    $rows = $takeover->items->values();
    $padTo = max(8, $rows->count());
@endphp
<x-print-shell
    :document-title="$takeover->reference_no.' - IT Device Take Over Form'"
    document-heading="IT Device Take Over Form"
    :organization="$takeover->organization"
    :back-url="route('takeovers.show', $takeover)">

    <div class="meta">
        <span><strong>Ref. No:</strong> {{ $takeover->reference_no }}</span>
        <span><strong>Reason:</strong> {{ $takeover->reason->label() }}</span>
        <span><strong>Takeover Date:</strong> {{ $takeover->takeover_date->format('d-M-Y') }}</span>
    </div>

    <table class="info">
        <tr><td class="k">Name:</td><td class="v">{{ $s['name'] ?? '' }}</td><td class="k">Department:</td><td class="v">{{ $s['department'] ?? '' }}</td></tr>
        <tr><td class="k">Designation:</td><td class="v">{{ $s['designation'] ?? '' }}</td><td class="k">Employee ID:</td><td class="v">{{ $s['employee_code'] ?? '' }}</td></tr>
        <tr><td class="k">Date of Joining :</td><td class="v">{{ $date($s['joining_date'] ?? null) }}</td><td class="k">End of Date:</td><td class="v">{{ $date($s['end_date'] ?? null) }}</td></tr>
        <tr><td class="k">Email Address:</td><td class="v">{{ $s['email'] ?? '' }}</td><td class="k">Phone Number:</td><td class="v">{{ $s['mobile'] ?? '' }}</td></tr>
        <tr><td class="k">PABX:</td><td class="v">{{ $s['pabx'] ?? '' }}</td><td class="k">Floor:</td><td class="v">{{ $s['floor'] ?? '' }}</td></tr>
    </table>

    <table class="items">
        <thead><tr><th class="sl">Sl no</th><th class="name">Name Of Item</th><th>Product Description</th><th class="qty">Issued</th><th class="qty">Returned</th><th style="width:13%">Condition</th><th style="width:20%">Remarks / Missing</th></tr></thead>
        <tbody>
            @for ($i = 0; $i < $padTo; $i++)
                @php $item = $rows->get($i); $a = $item?->assignment; @endphp
                <tr>
                    <td class="sl">{{ $i + 1 }}</td>
                    <td class="name">{{ $a?->category->name }}</td>
                    <td>
                        @if ($item)
                            {{ $item->device?->name ?? $a->category->name }}
                            <br><span class="small">@if ($item->device)Asset ID {{ $item->device->asset_code }}@if ($item->device->serial_number), S/N {{ $item->device->serial_number }}@endif, @endif issued {{ $a->handover->reference_no }}</span>
                        @endif
                    </td>
                    <td class="qty">{{ $a?->quantity }}</td>
                    <td class="qty">{{ $item?->quantity_returned }}</td>
                    <td>{{ $item?->return_condition->label() }}</td>
                    <td>
                        @if ($item)
                            {{ $item->damage_details ?: $item->remarks }}
                            @php $missing = $a->accessories->where('missing_quantity', '>', 0); @endphp
                            @if ($missing->isNotEmpty())<br><span class="small">Missing: {{ $missing->map(fn ($m) => $m->accessory->name.' ×'.$m->missing_quantity)->implode(', ') }}</span>@endif
                        @endif
                    </td>
                </tr>
            @endfor
        </tbody>
    </table>

    @if ($takeover->remarks)
        <p class="remarks-box"><strong>Remarks:</strong> {{ $takeover->remarks }}</p>
    @endif

    <div class="sign">
        <div>Returned by:<p class="who">{{ $s['name'] ?? '' }}</p></div>
        <div>Taken over by:<p class="who">{{ $takeover->takenOverBy->name }}</p></div>
    </div>
</x-print-shell>
