@props([
    'name',                 // event: open-{name}-modal
    'storeUrl',
    'defaults' => [],       // field defaults for "create"
    'createTitle',
    'icon' => 'plus',
    'size' => 'max-w-2xl',
    'subtitle' => null,
    'multipart' => false,
])
{{--
    Generic create / edit modal for Setup records. Put <x-crud.*> fields in the slot.
    Open: $dispatch('open-{name}-modal', { mode: 'create' }) or { mode: 'edit', url }
    The edit URL returns JSON { update_url, title, fields, ... }; `meta` holds it in the slot.
--}}
@php $formId = $name.'-modal-form'; @endphp
<div x-data="crudModal(@js(['storeUrl' => $storeUrl, 'defaults' => (object) $defaults]))" @open-{{ $name }}-modal.window="show($event.detail)">
    <x-ui.dialog :size="$size" :icon="$icon" :labelledby="$name.'-modal-title'">
        <x-slot:title><span x-text="editing ? 'Edit ' + (meta.title ?? '') : @js($createTitle)">{{ $createTitle }}</span></x-slot:title>
        <x-slot:subtitle>{{ $subtitle }}</x-slot:subtitle>

        <form id="{{ $formId }}" x-ref="form" @submit.prevent="save()" novalidate @if ($multipart) enctype="multipart/form-data" @endif class="px-6 py-5">
            <div x-show="loading" class="absolute inset-0 z-10 flex items-center justify-center bg-white/80 text-sm text-slate-500"><span class="spinner"></span><span class="ml-2.5 font-medium">Loading…</span></div>
            <p x-show="errors._general" x-text="errors._general" class="mb-4 rounded-md bg-red-50 px-3 py-2 text-sm text-red-700" role="alert"></p>
            <div class="grid gap-4 sm:grid-cols-2">
                {{ $slot }}
            </div>
        </form>

        <x-slot:footer>
            <x-ui.button variant="secondary" @click="close()" ::disabled="saving">Cancel</x-ui.button>
            <x-ui.button type="submit" :form="$formId" icon="check" ::disabled="saving || loading">
                <span x-text="saving ? 'Saving…' : (editing ? 'Save changes' : 'Create')">Save</span>
            </x-ui.button>
        </x-slot:footer>
    </x-ui.dialog>
</div>
