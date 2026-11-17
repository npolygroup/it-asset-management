{{-- Page links only; the "Showing x–y of z" summary lives in the table footer. --}}
@if ($paginator->hasPages())
    <nav class="flex items-center gap-1" aria-label="Pagination">
        @php
            $btn = 'inline-flex h-8 min-w-8 items-center justify-center rounded-md px-2 text-xs font-medium transition-colors';
            $idle = $btn.' text-ink-700 hover:bg-white hover:shadow-sm hover:ring-1 hover:ring-slate-200';
        @endphp
        @if ($paginator->onFirstPage())
            <span class="{{ $btn }} text-slate-300" aria-disabled="true"><x-icon name="chevron-right" class="size-4 rotate-180" /><span class="sr-only">Previous</span></span>
        @else
            <a href="{{ $paginator->previousPageUrl() }}" rel="prev" class="{{ $idle }}"><x-icon name="chevron-right" class="size-4 rotate-180" /><span class="sr-only">Previous</span></a>
        @endif

        @foreach ($elements as $element)
            @if (is_string($element))
                <span class="{{ $btn }} text-slate-400">{{ $element }}</span>
            @endif
            @if (is_array($element))
                @foreach ($element as $page => $url)
                    @if ($page == $paginator->currentPage())
                        <span class="{{ $btn }} bg-brand-600 text-white shadow-sm" aria-current="page">{{ $page }}</span>
                    @else
                        <a href="{{ $url }}" class="{{ $idle }} hidden sm:inline-flex">{{ $page }}</a>
                    @endif
                @endforeach
            @endif
        @endforeach

        @if ($paginator->hasMorePages())
            <a href="{{ $paginator->nextPageUrl() }}" rel="next" class="{{ $idle }}"><x-icon name="chevron-right" class="size-4" /><span class="sr-only">Next</span></a>
        @else
            <span class="{{ $btn }} text-slate-300" aria-disabled="true"><x-icon name="chevron-right" class="size-4" /><span class="sr-only">Next</span></span>
        @endif
    </nav>
@endif
