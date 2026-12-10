@props(['title', 'description' => null])
<div {{ $attributes->merge(['class' => 'mb-4 flex flex-wrap items-center justify-between gap-3']) }}>
    <div class="min-w-0">
        <h1 class="text-[1.375rem] leading-tight font-semibold tracking-[-0.01em] text-ink-900">{{ $title }}</h1>
        @if ($description)<p class="mt-0.5 max-w-2xl text-[13px] text-slate-500">{{ $description }}</p>@endif
    </div>
    @if ($slot->isNotEmpty())
        <div class="flex flex-wrap items-center gap-2">{{ $slot }}</div>
    @endif
</div>
