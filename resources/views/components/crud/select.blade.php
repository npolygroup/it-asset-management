@props(['name', 'label', 'options' => [], 'required' => false, 'placeholder' => null, 'hint' => null, 'wide' => false, 'createOnly' => false, 'editText' => null])
{{-- Select bound to `form.{name}`. createOnly: on edit, show `editText` (a JS expression) instead. --}}
<div @class(['sm:col-span-2' => $wide])>
    <label class="form-label" for="cm_{{ $name }}">{{ $label }}@if ($required)<span class="text-red-500"> *</span>@endif</label>
    @if ($createOnly)
        <template x-if="editing"><p class="rounded-md border border-slate-200 bg-slate-50 px-3 py-2 text-sm text-slate-800" x-text="{{ $editText ?? "''" }}"></p></template>
    @endif
    <template x-if="{{ $createOnly ? '!editing' : 'true' }}">
        <select id="cm_{{ $name }}" name="{{ $name }}" x-model="form.{{ $name }}" @if ($required) required @endif
                {{ $attributes->merge(['class' => 'form-control']) }} :class="errors.{{ $name }} && 'is-invalid'">
            @if ($placeholder !== null)<option value="">{{ $placeholder }}</option>@endif
            @foreach ($options as $value => $text)
                <option value="{{ $value }}">{{ $text }}</option>
            @endforeach
        </select>
    </template>
    <p class="form-error" x-show="errors.{{ $name }}" x-text="errors.{{ $name }}"></p>
    @if ($hint)<p class="form-hint" x-show="!errors.{{ $name }}">{{ $hint }}</p>@endif
</div>
