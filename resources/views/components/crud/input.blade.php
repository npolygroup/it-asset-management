@props(['name', 'label', 'type' => 'text', 'required' => false, 'hint' => null, 'wide' => false, 'createOnly' => false])
{{-- Text-like field bound to `form.{name}` inside <x-crud-modal>. createOnly: read-only when editing. --}}
<div @class(['sm:col-span-2' => $wide])>
    <label class="form-label" for="cm_{{ $name }}">{{ $label }}@if ($required)<span class="text-red-500"> *</span>@endif</label>
    @if ($createOnly)
        <template x-if="editing"><p class="rounded-md border border-slate-200 bg-slate-50 px-3 py-2 text-sm text-slate-800" x-text="form.{{ $name }} || '—'"></p></template>
        <template x-if="!editing">
            <input id="cm_{{ $name }}" type="{{ $type }}" name="{{ $name }}" x-model="form.{{ $name }}" @if ($required) required @endif
                   {{ $attributes->merge(['class' => 'form-control']) }} :class="errors.{{ $name }} && 'is-invalid'">
        </template>
    @else
        <input id="cm_{{ $name }}" type="{{ $type }}" name="{{ $name }}" x-model="form.{{ $name }}" @if ($required) required @endif
               {{ $attributes->merge(['class' => 'form-control']) }} :class="errors.{{ $name }} && 'is-invalid'">
    @endif
    <p class="form-error" x-show="errors.{{ $name }}" x-text="errors.{{ $name }}"></p>
    @if ($hint)<p class="form-hint" x-show="!errors.{{ $name }}">{{ $hint }}</p>@endif
</div>
