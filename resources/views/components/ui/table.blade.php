@props(['paginator' => null, 'perPage' => true, 'search' => null, 'searchPlaceholder' => 'Search in this list…', 'title' => null])
{{--
    Data table: light tinted header that stays fixed while rows scroll inside the
    card, and a footer that always shows "Showing x–y of z", page links and a
    rows-per-page selector (?per_page=, honoured by controllers using perPage()).
    Put <thead>/<tbody> in the slot.
    search: instant filter over the rows on screen, shown in the header bar. On by
    default when the page passes no toolbar (toolbars carry the server-side search).
--}}
@php
    $isLengthAware = $paginator instanceof \Illuminate\Contracts\Pagination\LengthAwarePaginator;
    $current = (int) request('per_page', $paginator?->perPage() ?? 20);
    $multiPage = $paginator && $paginator->hasPages();
    $search ??= ! isset($toolbar);
@endphp
<div data-search-scope {{ $attributes->merge(['class' => 'overflow-hidden rounded-xl border border-slate-200/80 bg-white shadow-[0_1px_3px_rgba(20,33,61,0.06)]']) }}>
    @if ($search || $title)
        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 bg-white px-4 py-3">
            @if ($title)<h2 class="text-sm font-semibold text-ink-900">{{ $title }}</h2>@else<span class="text-xs text-slate-500">{{ $multiPage ? 'Quick filter applies to the rows on this page.' : '' }}</span>@endif
            @if ($search)<x-ui.table-search :placeholder="$multiPage ? 'Filter this page…' : $searchPlaceholder" />@endif
        </div>
    @endif
    @isset($toolbar)
        <div class="border-b border-slate-100 bg-white px-4 py-3">{{ $toolbar }}</div>
    @endisset

    <div class="table-scroll overflow-auto">
        <table class="data-table">{{ $slot }}</table>
    </div>

    @if ($paginator)
        <div class="flex flex-wrap items-center justify-between gap-3 border-t border-slate-200 bg-[#f7f9fd] px-4 py-2.5">
            <div class="flex items-center gap-4 text-xs text-slate-600">
                @if ($isLengthAware)
                    <span>
                        @if ($paginator->total())
                            Showing <strong class="text-ink-900 num">{{ number_format($paginator->firstItem()) }}–{{ number_format($paginator->lastItem()) }}</strong>
                            of <strong class="text-ink-900 num">{{ number_format($paginator->total()) }}</strong>
                        @else
                            No records
                        @endif
                    </span>
                @endif
                @if ($perPage)
                    <label class="flex items-center gap-2">
                        Rows per page
                        <select data-no-select2 class="rounded-md border border-slate-300 bg-white py-1 pr-7 pl-2 text-xs text-ink-900 focus:border-brand-500 focus:ring-2 focus:ring-brand-500/20 focus:outline-none"
                                data-per-page>
                            @foreach (\App\Http\Controllers\Controller::PER_PAGE_OPTIONS as $n)
                                <option value="{{ $n }}" @selected($current === $n)>{{ $n }}</option>
                            @endforeach
                        </select>
                    </label>
                @endif
            </div>
            @if ($paginator->hasPages())
                {{ $paginator->onEachSide(1)->links() }}
            @endif
        </div>
    @endif
</div>
