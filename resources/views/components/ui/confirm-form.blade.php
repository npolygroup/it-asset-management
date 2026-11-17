@props([
    'action', 'method' => 'POST', 'title' => 'Are you sure?', 'message' => '',
    'confirmLabel' => 'Confirm', 'tone' => 'danger', 'variant' => 'secondary', 'size' => 'md', 'icon' => null,
])
{{-- A form whose submit button opens the shared confirmation dialog first. --}}
<form method="POST" action="{{ $action }}" class="inline" x-data
      @submit.prevent="$dispatch('confirm', { title: @js($title), message: @js($message), confirmLabel: @js($confirmLabel), tone: @js($tone), form: $el })">
    @csrf
    @if (strtoupper($method) !== 'POST') @method($method) @endif
    <x-ui.button type="submit" :variant="$variant" :size="$size" :icon="$icon" {{ $attributes }}>{{ $slot }}</x-ui.button>
</form>
