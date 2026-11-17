@props(['label' => 'Actions'])
{{--
    "⋮" button that opens a small action menu for a table row.
    The menu is teleported to <body> with fixed positioning, so the table's
    scroll area can never clip it. Put <x-ui.menu-item> entries in the slot.
--}}
<div x-data="rowMenu" class="inline-flex" {{ $attributes }}>
    <button type="button" x-ref="trigger" @click="toggle()" :aria-expanded="open" aria-haspopup="menu" aria-label="{{ $label }}"
            class="inline-flex size-8 items-center justify-center rounded-md text-slate-500 transition-colors hover:bg-brand-50 hover:text-brand-700 focus:outline-none focus-visible:ring-2 focus-visible:ring-brand-500/40"
            :class="open && 'bg-brand-50 text-brand-700'">
        <x-icon name="dots-vertical" class="size-5" />
    </button>
    <template x-teleport="body">
        <div x-show="open" x-cloak x-transition.origin.top.right x-ref="menu" role="menu" :style="style"
             @click.outside="if (! $refs.trigger.contains($event.target)) close()" @keydown.escape.window="close()"
             class="fixed z-[65] w-44 overflow-hidden rounded-lg border border-slate-200 bg-white py-1 shadow-xl ring-1 ring-ink-900/5">
            {{ $slot }}
        </div>
    </template>
</div>
