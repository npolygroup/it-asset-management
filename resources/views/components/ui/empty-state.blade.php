@props(['icon' => 'search', 'title' => 'Nothing here yet', 'description' => null])
<div {{ $attributes->merge(['class' => 'flex flex-col items-center px-6 py-12 text-center']) }}>
    <span class="flex size-11 items-center justify-center rounded-full bg-slate-100 text-slate-400">
        <x-icon :name="$icon" />
    </span>
    <p class="mt-3 text-sm font-semibold text-slate-800">{{ $title }}</p>
    @if ($description)<p class="mt-1 max-w-sm text-sm text-slate-500">{{ $description }}</p>@endif
    @if ($slot->isNotEmpty())<div class="mt-4">{{ $slot }}</div>@endif
</div>
