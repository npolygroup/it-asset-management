@props(['name', 'value' => '1', 'checked' => false, 'label', 'description' => null])
<label {{ $attributes->merge(['class' => 'flex cursor-pointer items-start gap-2.5']) }}>
    <input type="checkbox" name="{{ $name }}" value="{{ $value }}" @checked($checked)
           class="mt-0.5 size-4 shrink-0 rounded border-slate-300 accent-brand-700 focus:ring-2 focus:ring-brand-500/30">
    <span class="min-w-0">
        <span class="block text-sm text-slate-800">{{ $label }}</span>
        @if ($description)<span class="block text-xs text-slate-500">{{ $description }}</span>@endif
    </span>
</label>
