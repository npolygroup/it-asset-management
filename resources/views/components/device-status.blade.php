@props(['status'])
@php
    $dots = [
        'available' => 'bg-signal-available', 'assigned' => 'bg-signal-assigned', 'under_maintenance' => 'bg-signal-maintenance',
        'damaged' => 'bg-signal-damaged', 'lost' => 'bg-signal-lost', 'retired' => 'bg-signal-retired', 'disposed' => 'bg-signal-disposed',
    ];
@endphp
<span {{ $attributes->merge(['class' => 'inline-flex items-center gap-1.5 rounded-full border border-slate-200 bg-white py-0.5 pr-2 pl-1.5 text-xs font-medium whitespace-nowrap text-slate-700']) }}>
    <span class="size-2 rounded-full {{ $dots[$status->value] }}"></span>{{ $status->label() }}
</span>
