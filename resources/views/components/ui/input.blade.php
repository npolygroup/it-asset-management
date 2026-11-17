@props(['name', 'label' => null, 'type' => 'text', 'value' => null, 'required' => false, 'hint' => null, 'id' => null])
@php
    $id ??= 'f_'.str_replace(['[', ']', '.'], '_', $name);
    $errorKey = str_replace(['[', ']'], ['.', ''], $name);
    $hasError = $errors->has($errorKey);
@endphp
<div {{ $attributes->only('class') }}>
    @if ($label)
        <label for="{{ $id }}" class="form-label">{{ $label }}@if($required)<span class="text-red-500"> *</span>@endif</label>
    @endif
    <input id="{{ $id }}" name="{{ $name }}" type="{{ $type }}"
           @if ($type !== 'password') value="{{ old($errorKey, $value) }}" @endif
           @if ($required) required @endif
           @if ($hasError) aria-invalid="true" aria-describedby="{{ $id }}_error" @endif
           {{ $attributes->except('class')->merge(['class' => 'form-control'.($hasError ? ' is-invalid' : '')]) }}>
    @if ($hasError)
        <p id="{{ $id }}_error" class="form-error">{{ $errors->first($errorKey) }}</p>
    @elseif ($hint)
        <p class="form-hint">{{ $hint }}</p>
    @endif
</div>
