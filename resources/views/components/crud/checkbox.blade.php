@props(['name', 'label', 'description' => null, 'disabledWhen' => 'false'])
{{-- Boolean bound to `form.{name}`; always submits 0/1. disabledWhen: JS expression that locks it. --}}
<label class="flex cursor-pointer items-start gap-2.5 sm:col-span-2" :class="({{ $disabledWhen }}) && 'cursor-not-allowed opacity-60'">
    <input type="hidden" name="{{ $name }}" :value="form.{{ $name }} ? 1 : 0">
    <input type="checkbox" x-model="form.{{ $name }}" :disabled="{{ $disabledWhen }}" class="mt-0.5 size-4 shrink-0 accent-brand-700">
    <span>
        <span class="block text-sm text-slate-800">{{ $label }}</span>
        @if ($description)<span class="block text-xs text-slate-500">{{ $description }}</span>@endif
        {{ $slot }}
        <span class="form-error block" x-show="errors.{{ $name }}" x-text="errors.{{ $name }}"></span>
    </span>
</label>
