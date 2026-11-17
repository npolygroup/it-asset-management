@props(['size' => 'max-w-3xl', 'icon' => 'plus', 'labelledby' => null])
{{--
    Modal shell shared by every form modal. Lives inside an Alpine component that
    exposes `open` and `close()`. Fits the viewport: the coloured header and the
    footer stay fixed, only the body (x-ref="body") scrolls.
    Slots: title, subtitle (optional), footer (optional), default = body.
    Submit buttons in the footer use form="…" to target the form in the body.
--}}
@php $titleId = $labelledby ?? 'dlg-'.\Illuminate\Support\Str::random(6); @endphp
<div x-cloak x-show="open" class="fixed inset-0 z-[60] flex items-center justify-center p-3 sm:p-6"
     role="dialog" aria-modal="true" aria-labelledby="{{ $titleId }}" @keydown.escape.window="open && close()" {{ $attributes }}>
    <div x-show="open" x-transition.opacity class="fixed inset-0 bg-ink-950/55 backdrop-blur-[2px]" @click="close()"></div>

    <div x-show="open" x-transition
         class="relative flex max-h-[calc(100dvh-1.5rem)] w-full {{ $size }} flex-col overflow-hidden rounded-xl bg-white shadow-2xl sm:max-h-[calc(100dvh-3rem)]">
        <div class="relative flex shrink-0 items-start justify-between gap-4 overflow-hidden bg-linear-to-r from-ink-900 via-brand-800 to-brand-600 px-6 py-4 text-white">
            <div class="pointer-events-none absolute inset-y-0 right-0 w-1/3 opacity-10"
                 style="background-image: repeating-linear-gradient(90deg, #fff 0 1px, transparent 1px 12px);"></div>
            <div class="relative flex items-center gap-3">
                <span class="flex size-10 shrink-0 items-center justify-center rounded-full bg-white/15 ring-1 ring-white/25">
                    <x-icon :name="$icon" />
                </span>
                <div>
                    <h2 id="{{ $titleId }}" class="text-base font-semibold text-white">{{ $title }}</h2>
                    @if (isset($subtitle) && $subtitle->isNotEmpty())<p class="text-xs text-brand-100">{{ $subtitle }}</p>@endif
                </div>
            </div>
            <button type="button" @click="close()" class="relative rounded-md p-1 text-brand-100 hover:bg-white/15 hover:text-white" aria-label="Close">
                <x-icon name="x" />
            </button>
        </div>

        <div x-ref="body" class="relative min-h-0 flex-1 overflow-y-auto overscroll-contain">
            {{ $slot }}
        </div>

        @isset($footer)
            <div class="flex shrink-0 flex-wrap items-center justify-end gap-2 border-t border-slate-200 bg-[#f7f9fd] px-6 py-3.5">
                {{ $footer }}
            </div>
        @endisset
    </div>
</div>
