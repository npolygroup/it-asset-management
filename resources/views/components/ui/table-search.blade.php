@props(['placeholder' => 'Search in this list…', 'label' => 'Search rows'])
{{-- Instant row filter for the data tables in the nearest [data-search-scope] (see tableSearch in app.js). --}}
<div x-data="tableSearch" {{ $attributes->merge(['class' => 'relative w-full sm:max-w-xs']) }}>
    <x-icon name="search" class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-slate-400" />
    <input x-ref="input" type="search" x-model="q" @input.debounce.120ms="filter()" @keydown.escape="clear()"
           placeholder="{{ $placeholder }}" aria-label="{{ $label }}" autocomplete="off"
           class="form-control !py-1.5 pr-16 pl-9">
    <span x-cloak x-show="matches !== null" class="pointer-events-none absolute top-1/2 right-3 -translate-y-1/2 rounded bg-brand-50 px-1.5 py-0.5 text-[11px] font-semibold text-brand-700 num"
          x-text="matches + (matches === 1 ? ' match' : ' matches')"></span>
</div>
