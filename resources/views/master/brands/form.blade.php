@php $editing = $brand->exists; @endphp
<x-layouts.app :title="$editing ? 'Edit brand' : 'New brand'"
               :breadcrumbs="['Brands' => route('brands.index'), ($editing ? $brand->name : 'New') => null]">
    <x-ui.page-header :title="$editing ? 'Edit '.$brand->name : 'New brand'" />

    <form method="POST" action="{{ $editing ? route('brands.update', $brand) : route('brands.store') }}" class="max-w-2xl space-y-6">
        @csrf
        @if ($editing) @method('PUT') @endif

        <x-ui.card title="Details">
            <x-ui.input name="name" label="Brand name" :value="$brand->name" required maxlength="100" />
            <div class="mt-5 border-t border-slate-100 pt-4">
                <input type="hidden" name="is_active" value="0">
                <x-ui.checkbox name="is_active" :checked="old('is_active', $brand->is_active)" label="Active" />
            </div>
        </x-ui.card>

        <div class="flex justify-end gap-2">
            <x-ui.button variant="secondary" :href="route('brands.index')">Cancel</x-ui.button>
            <x-ui.button type="submit" icon="check">{{ $editing ? 'Save changes' : 'Create brand' }}</x-ui.button>
        </div>
    </form>
</x-layouts.app>
