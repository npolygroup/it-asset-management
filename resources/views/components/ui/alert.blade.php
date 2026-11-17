@props(['type' => 'info', 'title' => null])
@php
    $styles = [
        'info' => ['border-brand-200 bg-brand-50 text-brand-900', 'info', 'text-brand-600'],
        'success' => ['border-emerald-200 bg-emerald-50 text-emerald-900', 'check-circle', 'text-emerald-600'],
        'warning' => ['border-amber-200 bg-amber-50 text-amber-900', 'alert', 'text-amber-600'],
        'error' => ['border-red-200 bg-red-50 text-red-900', 'alert', 'text-red-600'],
    ][$type];
@endphp
<div {{ $attributes->merge(['class' => "flex gap-3 rounded-lg border px-4 py-3 text-sm {$styles[0]}"]) }} role="{{ $type === 'error' ? 'alert' : 'status' }}">
    <x-icon :name="$styles[1]" class="mt-0.5 size-4 shrink-0 {{ $styles[2] }}" />
    <div class="min-w-0 flex-1">
        @if ($title)<p class="font-semibold">{{ $title }}</p>@endif
        <div @class(['mt-0.5' => $title])>{{ $slot }}</div>
    </div>
</div>
