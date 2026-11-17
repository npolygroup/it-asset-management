@props(['href' => null, 'icon' => null, 'danger' => false])
{{-- One entry in <x-ui.row-actions>. A link when href is given, otherwise a button. Clicking closes the menu. --}}
@php
    $classes = 'flex w-full items-center gap-2.5 px-3.5 py-2 text-left text-sm transition-colors focus:outline-none '
        .($danger ? 'text-red-600 hover:bg-red-50 focus:bg-red-50' : 'text-slate-700 hover:bg-brand-50 hover:text-brand-800 focus:bg-brand-50');
@endphp
@if ($href)
    <a href="{{ $href }}" role="menuitem" {{ $attributes->merge(['class' => $classes]) }} x-on:click="close()">
        @if ($icon)<x-icon :name="$icon" class="size-4 opacity-70" />@endif{{ $slot }}
    </a>
@else
    <button type="button" role="menuitem" {{ $attributes->merge(['class' => $classes]) }} x-on:click="close()">
        @if ($icon)<x-icon :name="$icon" class="size-4 opacity-70" />@endif{{ $slot }}
    </button>
@endif
