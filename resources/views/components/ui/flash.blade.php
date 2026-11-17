@php
    $messages = collect(['success', 'error', 'warning', 'info'])
        ->filter(fn ($type) => session()->has($type))
        ->map(fn ($type) => ['type' => $type, 'text' => session($type)])
        ->values();
@endphp
{{-- Toasts: server flash data, plus client toasts sent with window `toast` events. --}}
<div x-data="toasts(@js($messages))" @toast.window="push($event.detail)"
     class="pointer-events-none fixed inset-x-4 top-4 z-[95] flex flex-col items-end gap-2 sm:inset-x-auto sm:right-6" aria-live="polite">
    <template x-for="t in items" :key="t.id">
        <div x-show="t.show" x-transition.opacity.duration.300ms
             class="pointer-events-auto flex w-full items-start gap-3 rounded-lg border border-slate-200 bg-white px-4 py-3 shadow-lg sm:w-96"
             :class="{ 'border-l-4 border-l-emerald-500': t.type === 'success', 'border-l-4 border-l-red-500': t.type === 'error', 'border-l-4 border-l-amber-500': t.type === 'warning', 'border-l-4 border-l-brand-500': t.type === 'info' }">
            <span class="mt-0.5 shrink-0" :class="{ 'text-emerald-600': t.type === 'success', 'text-red-600': t.type === 'error', 'text-amber-600': t.type === 'warning', 'text-brand-600': t.type === 'info' }">
                <x-icon name="check-circle" class="size-5" x-show="t.type === 'success'" />
                <x-icon name="alert" class="size-5" x-show="t.type === 'error' || t.type === 'warning'" />
                <x-icon name="info" class="size-5" x-show="t.type === 'info'" />
            </span>
            <p class="flex-1 text-sm text-slate-700" x-text="t.text"></p>
            <button type="button" @click="dismiss(t.id)" class="text-slate-400 hover:text-slate-600" aria-label="Dismiss"><x-icon name="x" class="size-4" /></button>
        </div>
    </template>
</div>
