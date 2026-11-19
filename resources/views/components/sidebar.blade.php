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
    $sections = $menu->groupBy(fn ($i) => $i['section'] ?? 'Menu');

    // Lower-cased text the quick search matches against (a group matches on its children too).
    $haystack = fn (array $i) => Str::lower($i['label'].' '.collect($i['children'] ?? [])->pluck('label')->implode(' '));

    $role = $user->roles->sortByDesc('level')->first();
    $initials = collect(explode(' ', $user->name))->map(fn ($p) => mb_substr($p, 0, 1))->take(2)->implode('');
@endphp
{{--
    Floating glass sidebar. Expanded: labelled list with search. Collapsed (desktop only, the `rail:` variant):
    an icon rail where hovering a tile shows its name and a group shows its pages in a glass flyout.
--}}
<aside x-data="navSearch(@js($menu->map($haystack)->values()))" @keydown.window.ctrl.k.prevent="focusSearch()" @keydown.window.meta.k.prevent="focusSearch()"
       class="glass-sidebar fixed inset-y-3 left-3 z-40 flex w-[272px] -translate-x-[calc(100%+1.5rem)] flex-col transition-[width,translate] duration-300 ease-[cubic-bezier(.2,.8,.2,1)] lg:translate-x-0 rail:w-[84px]"
       :class="sidebar && 'translate-x-0'" aria-label="Main navigation">

    {{-- Collapse / expand handle on the panel edge (desktop only) --}}
    <button type="button" @click="$store.rail.toggle()"
            class="glass-knob absolute top-7 -right-3.5 z-10 hidden size-7 items-center justify-center rounded-full text-ink-500 hover:text-ink-900 lg:flex"
            :aria-label="$store.rail.collapsed ? 'Expand sidebar' : 'Collapse sidebar'" :aria-expanded="!$store.rail.collapsed">
        <x-icon name="chevron-right" class="size-4 rotate-180 transition-transform duration-300 rail:rotate-0" />
    </button>

    {{-- Brand --}}
    <div class="flex shrink-0 items-center gap-3 px-4 pt-4 pb-3 rail:justify-center rail:px-0">
        <a href="{{ route('dashboard') }}" class="flex min-w-0 items-center gap-3" aria-label="ITAMS home">
            <span class="tile tile--brand size-11 shrink-0 rounded-[14px]">
                <span class="text-[13px] font-black tracking-tight text-white">IT<span class="text-accent-500">A</span></span>
            </span>
            <span class="min-w-0 leading-tight rail:hidden">
                <span class="block text-[15px] font-bold tracking-wide text-ink-900">ITAMS</span>
                <span class="block truncate text-[11.5px] text-ink-500">National Polymer Group PLC.</span>
            </span>
        </a>
        <button type="button" class="ml-auto rounded-lg p-1.5 text-ink-500 hover:bg-white/60 hover:text-ink-900 lg:hidden" @click="sidebar = false" aria-label="Close menu">
            <x-icon name="x" />
        </button>
    </div>

    {{-- Search (expanded) / search tile (rail) --}}
    <div class="shrink-0 px-3 pb-2 rail:px-0">
        <label class="glass-inset flex items-center gap-2 rounded-xl px-3 py-2 rail:hidden">
            <x-icon name="search" class="size-4 shrink-0 text-ink-400" />
            <input x-ref="search" x-model="q" @keydown.escape="q = ''; $el.blur()" type="search" placeholder="Search menu"
                   class="min-w-0 flex-1 border-0 bg-transparent p-0 text-[13.5px] text-ink-800 placeholder:text-ink-400 focus:ring-0 focus:outline-none" aria-label="Search menu">
            <kbd class="rounded-md border border-ink-200/70 bg-white/60 px-1.5 py-px font-sans text-[10.5px] font-medium text-ink-400" x-show="!q">Ctrl K</kbd>
        </label>
        <div x-data="railItem" class="hidden justify-center rail:flex">
            <button type="button" x-ref="anchor" @mouseenter="show()" @mouseleave="hide()" @focus="show()" @blur="hide()"
                    @click="focusSearch()" class="tile tile--glass size-11 rounded-[14px] text-ink-600" aria-label="Search menu">
                <x-icon name="search" class="size-[18px]" />
            </button>
            <template x-teleport="body">
                <div x-cloak x-show="fly" x-transition.opacity.duration.150ms :style="style" class="glass-tip">Search <span class="text-ink-400">Ctrl K</span></div>
            </template>
        </div>
    </div>

    <nav class="nav-scroll flex-1 overflow-x-hidden overflow-y-auto px-3 pt-1 pb-3 rail:px-0">
        @foreach ($sections as $section => $items)
            <p x-show="!q" class="px-3 pt-3 pb-1.5 text-[11px] font-semibold tracking-wider text-ink-400 uppercase rail:hidden">{{ $section }}</p>
            <div class="hidden rail:mx-auto rail:my-2.5 rail:block rail:h-px rail:w-8 rail:bg-ink-300/40" aria-hidden="true"></div>

            <ul class="space-y-1 rail:space-y-2">
                @foreach ($items as $item)
                    <li x-show="matches(@js($haystack($item)))" class="tile--{{ $item['tone'] ?? 'blue' }}"
                        @if (isset($item['children'])) x-data="menuGroup(@js($item['key']), @js($item['active']), @js($anyGroupActive))" @endif>
                        <div x-data="railItem" class="relative">
                            @if ($item['active'])
                                <span class="absolute top-1/2 left-1.5 hidden size-1.5 -translate-y-1/2 rounded-full bg-ink-700 rail:block" aria-hidden="true"></span>
                            @endif

                            @if (isset($item['children']))
                                <button type="button" x-ref="anchor" @click="railMode() ? toggleFly() : toggle()" :aria-expanded="railMode() ? fly : (open || !!q)"
                                        @mouseenter="show()" @mouseleave="hide()"
                                        @class(['nav-row group w-full text-left', 'is-active' => $item['active']])>
                            @else
                                <a href="{{ route($item['route']) }}" x-ref="anchor" @if ($item['active']) aria-current="page" @endif
                                   @mouseenter="show()" @mouseleave="hide()" @focus="show()" @blur="hide()"
                                   @class(['nav-row group', 'is-active' => $item['active']])>
                            @endif
                                <span class="tile tile--{{ $item['tone'] ?? 'blue' }} nav-tile">
                                    <x-icon :name="$item['icon']" class="size-[17px] rail:size-5" />
                                </span>
                                <span class="flex-1 truncate rail:hidden">{{ $item['label'] }}</span>
                                @isset($item['children'])
                                    <x-icon name="chevron-down" class="size-4 shrink-0 text-ink-400 transition-transform duration-200 rail:hidden" ::class="(open || q) && 'rotate-180'" />
                                @endisset
                            @if (isset($item['children']))
                                </button>
                            @else
                                </a>
                            @endif

                            {{-- Rail mode: name tooltip, or the group's pages in a flyout --}}
                            <template x-teleport="body">
                                @if (isset($item['children']))
                                    <div x-cloak x-ref="pop" x-show="fly" x-transition.opacity.duration.150ms :style="style" @mouseenter="keep()" @mouseleave="hide()"
                                         @keydown.escape.window="fly = false" class="glass-pop tile--{{ $item['tone'] ?? 'blue' }}" role="menu" aria-label="{{ $item['label'] }}">
                                        <div class="glass-pop-head">
                                            <span class="tile tile--{{ $item['tone'] ?? 'blue' }} size-8 rounded-[0.6rem]"><x-icon :name="$item['icon']" class="size-4" /></span>
                                            <span>{{ $item['label'] }}<small>{{ count($item['children']) }} {{ \Illuminate\Support\Str::plural('page', count($item['children'])) }}</small></span>
                                        </div>
                                        @foreach ($item['children'] as $child)
                                            @php $childActive = $isActive($child); @endphp
                                            <a href="{{ route($child['route']) }}" role="menuitem" @if ($childActive) aria-current="page" @endif
                                               @class(['glass-chip', 'is-active' => $childActive])>
                                                <span class="glass-chip-dot"></span>
                                                {{ $child['label'] }}
                                            </a>
                                        @endforeach
                                    </div>
                                @else
                                    <div x-cloak x-show="fly" x-transition.opacity.duration.150ms :style="style" class="glass-tip">{{ $item['label'] }}</div>
                                @endif
                            </template>
                        </div>

                        @isset($item['children'])
                            <ul x-show="open || q" x-collapse @if (! $item['active']) x-cloak @endif class="nav-children rail:hidden">
                                @foreach ($item['children'] as $child)
                                    @php $childActive = $isActive($child); @endphp
                                    <li x-show="matches(@js(Str::lower($child['label'].' '.$item['label'])))">
                                        <a href="{{ route($child['route']) }}" @if ($childActive) aria-current="page" @endif
                                           @class(['nav-child', 'is-active' => $childActive])>{{ $child['label'] }}</a>
                                    </li>
                                @endforeach
                            </ul>
                        @endisset
                    </li>
                @endforeach
            </ul>
        @endforeach

        <p x-cloak x-show="q && !anyMatch" class="px-3 py-6 text-center text-[13px] text-ink-400">No menu item matches “<span x-text="q"></span>”.</p>
    </nav>

    {{-- Signed-in user --}}
    <div class="shrink-0 p-3 pt-1 rail:px-0">
        <div class="glass-inset flex items-center gap-3 rounded-2xl p-2 rail:mx-auto rail:w-fit rail:rounded-full rail:p-1" title="{{ $user->name }}">
            <span class="relative flex size-9 shrink-0 items-center justify-center rounded-full bg-gradient-to-br from-brand-500 to-brand-800 text-xs font-bold text-white ring-2 ring-white/80">
                {{ $initials }}
                <span class="absolute -right-0.5 -bottom-0.5 size-2.5 rounded-full bg-emerald-500 ring-2 ring-white" aria-hidden="true"></span>
            </span>
            <span class="min-w-0 leading-tight rail:hidden">
                <span class="block truncate text-[13px] font-semibold text-ink-900">{{ $user->name }}</span>
                <span class="block truncate text-[11.5px] text-ink-500">{{ $role?->label ?? 'No role' }}</span>
            </span>
        </div>
    </div>
</aside>
