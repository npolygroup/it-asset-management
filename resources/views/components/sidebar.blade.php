@php
    $user = auth()->user();
    // An item shows only if its route is built and the user holds the permission (the backend re-checks every request).
    $visible = fn (array $item) => Route::has($item['route']) && $user->can($item['permission']);
    $isActive = fn (array $item) => request()->routeIs($item['route'], Str::beforeLast($item['route'], '.').'.*');

    $menu = collect(config('itams.menu'))->map(function ($item) use ($visible, $isActive) {
        if (isset($item['children'])) {
            $item['children'] = array_values(array_filter($item['children'], $visible));
            $item['active'] = collect($item['children'])->contains($isActive);

            return $item['children'] ? $item : null;
        }
        $item['active'] = $isActive($item);

        return $visible($item) ? $item : null;
    })->filter();
    $anyGroupActive = $menu->contains(fn ($i) => isset($i['children']) && $i['active']);
@endphp
<aside class="fixed inset-y-0 left-0 z-40 flex w-64 -translate-x-full flex-col glass-sidebar transition-transform duration-200 lg:translate-x-0"
       :class="sidebar && 'translate-x-0'" aria-label="Main navigation">
    <div class="flex h-16 shrink-0 items-center justify-between border-b border-white/15 px-5">
        <a href="{{ route('dashboard') }}"><x-brand dark /></a>
        <button type="button" class="rounded p-1 text-ink-300 hover:text-white lg:hidden" @click="sidebar = false" aria-label="Close menu">
            <x-icon name="x" />
        </button>
    </div>

    <nav class="flex-1 space-y-0.5 overflow-y-auto px-3 pt-2 pb-6">
        @foreach ($menu as $item)
            @if (isset($item['children']))
                <div x-data="menuGroup(@js($item['key']), @js($item['active']), @js($anyGroupActive))">
                    <button type="button" @click="toggle()" :aria-expanded="open"
                            @class([
                                'flex w-full items-center gap-3 rounded-md px-3 py-2 text-left text-[13.5px] font-medium transition-colors',
                                'text-white' => $item['active'],
                                'text-ink-200 hover:bg-white/5 hover:text-white' => ! $item['active'],
                            ])>
                        <x-icon :name="$item['icon']" class="size-[18px] shrink-0 {{ $item['active'] ? 'text-white' : 'text-ink-400' }}" />
                        <span class="flex-1">{{ $item['label'] }}</span>
                        <x-icon name="chevron-down" class="size-4 text-ink-400 transition-transform duration-200" ::class="open && 'rotate-180'" />
                    </button>
                    <ul x-show="open" x-collapse @if (! $item['active']) x-cloak @endif class="relative mt-0.5 mb-1 ml-[1.35rem] border-l border-white/10">
                        @foreach ($item['children'] as $child)
                            @php $childActive = $isActive($child); @endphp
                            <li>
                                <a href="{{ route($child['route']) }}" @if ($childActive) aria-current="page" @endif
                                   @class([
                                       'relative -ml-px block border-l-2 py-1.5 pr-3 pl-4 text-[13px] transition-colors',
                                       'border-accent-500 font-medium text-white' => $childActive,
                                       'border-transparent text-ink-300 hover:border-ink-400 hover:text-white' => ! $childActive,
                                   ])>{{ $child['label'] }}</a>
                            </li>
                        @endforeach
                    </ul>
                </div>
            @else
                <a href="{{ route($item['route']) }}" @if ($item['active']) aria-current="page" @endif
                   @class([
                       'flex items-center gap-3 rounded-md px-3 py-2 text-[13.5px] font-medium transition-colors',
                       'bg-white/10 text-white shadow-[inset_2px_0_0_var(--color-accent-500)]' => $item['active'],
                       'text-ink-200 hover:bg-white/5 hover:text-white' => ! $item['active'],
                   ])>
                    <x-icon :name="$item['icon']" class="size-[18px] shrink-0 {{ $item['active'] ? 'text-white' : 'text-ink-400' }}" />
                    {{ $item['label'] }}
                </a>
            @endif
        @endforeach
    </nav>

    <div class="border-t border-white/10 px-5 py-3">
        <p class="text-[11px] text-ink-400">Department of IT &amp; MIS</p>
    </div>
</aside>
