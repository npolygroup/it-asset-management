@props(['title', 'description' => null])
<div {{ $attributes->merge(['class' => 'mb-6 flex flex-wrap items-end justify-between gap-4']) }}>
    <div class="min-w-0">
        <h1 class="text-[1.625rem] leading-tight font-semibold tracking-[-0.01em] text-ink-900">{{ $title }}</h1>
        @if ($description)<p class="mt-1.5 max-w-2xl text-sm text-slate-500">{{ $description }}</p>@endif
    </div>
    @if ($slot->isNotEmpty())
        <div class="flex flex-wrap items-center gap-2">{{ $slot }}</div>
    @endif
</div>
