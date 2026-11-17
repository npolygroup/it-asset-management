@props(['items' => []])
{{-- $items: ['Label' => url|null, ...]; last item is the current page. Styled for the navy top bar. --}}
<nav {{ $attributes }} aria-label="Breadcrumb">
    <ol class="flex items-center gap-1.5 truncate text-sm">
        <li><a href="{{ route('dashboard') }}" class="text-ink-300 hover:text-white" aria-label="Dashboard"><x-icon name="home" class="size-4" /></a></li>
        @foreach ($items as $label => $url)
            <li class="flex min-w-0 items-center gap-1.5">
                <x-icon name="chevron-right" class="size-3.5 shrink-0 text-ink-500" />
                @if ($url && ! $loop->last)
                    <a href="{{ $url }}" class="truncate text-ink-200 hover:text-white">{{ $label }}</a>
                @else
                    <span @class(['truncate', 'font-medium text-white' => $loop->last, 'text-ink-300' => ! $loop->last]) @if($loop->last) aria-current="page" @endif>{{ $label }}</span>
                @endif
            </li>
        @endforeach
    </ol>
</nav>
