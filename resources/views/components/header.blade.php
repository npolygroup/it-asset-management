@props(['breadcrumbs' => []])
@php
    $user = auth()->user();
    $role = $user->roles->sortByDesc('level')->first();
    $initials = collect(explode(' ', $user->name))->map(fn ($p) => mb_substr($p, 0, 1))->take(2)->implode('');
@endphp
{{-- Frosted navy top bar matching the glass sidebar; page content blurs underneath as it scrolls. --}}
<header class="glass-topbar sticky top-0 z-20 flex h-16 items-center gap-3 px-4 text-white sm:px-6 lg:px-8">
    <button type="button" class="-ml-1 rounded p-1.5 text-ink-200 hover:bg-white/10 hover:text-white lg:hidden" @click="sidebar = true" aria-label="Open menu">
        <x-icon name="menu" />
    </button>

    <x-breadcrumb :items="$breadcrumbs" class="min-w-0 flex-1" />

    <div class="relative" x-data="{ open: false }" @keydown.escape="open = false">
        <button type="button" @click="open = !open" class="flex items-center gap-3 rounded-md py-1 pr-1 pl-2 transition-colors hover:bg-white/10" :aria-expanded="open">
            <span class="hidden text-right sm:block">
                <span class="block text-sm leading-tight font-semibold text-white">{{ $user->name }}</span>
                <span class="block text-[11px] leading-tight text-ink-300">{{ $role?->label ?? 'No role' }}</span>
            </span>
            <span class="flex size-8 items-center justify-center rounded-full bg-white/15 text-xs font-bold text-white ring-1 ring-white/25">{{ $initials }}</span>
            <x-icon name="chevron-down" class="size-4 text-ink-300" />
        </button>

        <div x-cloak x-show="open" x-transition.origin.top.right @click.outside="open = false"
             class="absolute right-0 mt-2 w-56 overflow-hidden rounded-lg border border-slate-200 bg-white py-1 text-slate-700 shadow-lg">
            <div class="border-b border-slate-100 px-4 py-2.5">
                <p class="truncate text-sm font-semibold text-slate-800">{{ $user->username }}</p>
                <p class="truncate text-xs text-slate-500">{{ $user->email }}</p>
            </div>
            <a href="{{ route('password.edit') }}" class="flex items-center gap-2 px-4 py-2 text-sm text-slate-700 hover:bg-slate-50">
                <x-icon name="key" class="size-4 text-slate-400" /> Change password
            </a>
            <form method="POST" action="{{ route('logout') }}">
                @csrf
                <button type="submit" class="flex w-full items-center gap-2 px-4 py-2 text-left text-sm text-slate-700 hover:bg-slate-50">
                    <x-icon name="logout" class="size-4 text-slate-400" /> Sign out
                </button>
            </form>
        </div>
    </div>
</header>
