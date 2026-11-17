@php $editing = $category->exists; @endphp
<x-layouts.app :title="$editing ? 'Edit category' : 'New category'"
               :breadcrumbs="['Device Categories' => route('device-categories.index'), ($editing ? $category->name : 'New') => null]">
    <x-ui.page-header :title="$editing ? 'Edit '.$category->name : 'New device category'" />

    <form method="POST" action="{{ $editing ? route('device-categories.update', $category) : route('device-categories.store') }}" class="max-w-2xl space-y-6">
        @csrf
        @if ($editing) @method('PUT') @endif

        <x-ui.card title="Details">
            <div class="grid gap-5 sm:grid-cols-[1fr_2fr_1fr]">
                <x-ui.input name="code" label="Code" :value="$category->code" required minlength="2" maxlength="10" class="uppercase" hint="Asset ID prefix, e.g. LAP." />
                <x-ui.input name="name" label="Name" :value="$category->name" required maxlength="100" />
                <x-ui.input type="number" name="sort_order" label="Sort order" :value="$category->sort_order" min="0" max="65535" />
            </div>
        </x-ui.card>

        <x-ui.card title="Tracking">
            <div class="space-y-4">
                <input type="hidden" name="is_serialized" value="0">
                <x-ui.checkbox name="is_serialized" :checked="old('is_serialized', $category->is_serialized)" label="Serialized (tracked individually)"
                               description="Each item gets an asset ID and its own status. Untick for quantity items such as laptop bags or pen drives, which are tracked as stock." />
                @error('is_serialized')<p class="form-error">{{ $message }}</p>@enderror
                <input type="hidden" name="has_specs" value="0">
                <x-ui.checkbox name="has_specs" :checked="old('has_specs', $category->has_specs)" label="Has hardware specifications"
                               description="Shows processor, RAM, storage and operating system fields on devices." />
                <input type="hidden" name="is_active" value="0">
                <x-ui.checkbox name="is_active" :checked="old('is_active', $category->is_active)" label="Active" />
            </div>
        </x-ui.card>

        <div class="flex justify-end gap-2">
            <x-ui.button variant="secondary" :href="route('device-categories.index')">Cancel</x-ui.button>
            <x-ui.button type="submit" icon="check">{{ $editing ? 'Save changes' : 'Create category' }}</x-ui.button>
        </div>
    </form>
</x-layouts.app>
