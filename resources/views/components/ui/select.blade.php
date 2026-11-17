@props(['name', 'label' => null, 'options' => [], 'selected' => null, 'placeholder' => null, 'required' => false, 'hint' => null, 'id' => null])
{{-- $options: [value => label] --}}
@php
    $id ??= 'f_'.str_replace(['[', ']', '.'], '_', $name);
    $errorKey = str_replace(['[', ']'], ['.', ''], $name);
    $hasError = $errors->has($errorKey);
    $current = (string) old($errorKey, $selected);
@endphp
<div {{ $attributes->only('class') }}>
    @if ($label)
        <label for="{{ $id }}" class="form-label">{{ $label }}@if($required)<span class="text-red-500"> *</span>@endif</label>
    @endif
    <select id="{{ $id }}" name="{{ $name }}" @if ($required) required @endif
            @if ($hasError) aria-invalid="true" @endif
            {{ $attributes->except('class')->merge(['class' => 'form-control pr-8'.($hasError ? ' is-invalid' : '')]) }}>
        @if ($placeholder !== null)<option value="">{{ $placeholder }}</option>@endif
        @foreach ($options as $value => $text)
            <option value="{{ $value }}" @selected($current !== '' && $current === (string) $value)>{{ $text }}</option>
        @endforeach
    </select>
    @if ($hasError)
        <p class="form-error">{{ $errors->first($errorKey) }}</p>
    @elseif ($hint)
        <p class="form-hint">{{ $hint }}</p>
    @endif
</div>
