@php $editing = $supplier->exists; @endphp
<x-layouts.app :title="$editing ? 'Edit supplier' : 'New supplier'"
               :breadcrumbs="['Suppliers' => route('suppliers.index'), ($editing ? $supplier->name : 'New') => null]">
    <x-ui.page-header :title="$editing ? 'Edit '.$supplier->name : 'New supplier'" />

    <form method="POST" action="{{ $editing ? route('suppliers.update', $supplier) : route('suppliers.store') }}" class="max-w-2xl space-y-6">
        @csrf
        @if ($editing) @method('PUT') @endif

        <x-ui.card title="Details">
            <div class="grid gap-5 sm:grid-cols-2">
                <x-ui.input name="name" label="Supplier name" :value="$supplier->name" required maxlength="150" class="sm:col-span-2" />
                <x-ui.input name="contact_person" label="Contact person" :value="$supplier->contact_person" maxlength="150" />
                <x-ui.input name="phone" label="Phone" :value="$supplier->phone" maxlength="30" />
                <x-ui.input type="email" name="email" label="Email" :value="$supplier->email" maxlength="150" />
                <x-ui.input name="address" label="Address" :value="$supplier->address" maxlength="255" />
            </div>
            <div class="mt-5 border-t border-slate-100 pt-4">
                <input type="hidden" name="is_active" value="0">
                <x-ui.checkbox name="is_active" :checked="old('is_active', $supplier->is_active)" label="Active" />
            </div>
        </x-ui.card>

        <div class="flex justify-end gap-2">
            <x-ui.button variant="secondary" :href="route('suppliers.index')">Cancel</x-ui.button>
            <x-ui.button type="submit" icon="check">{{ $editing ? 'Save changes' : 'Create supplier' }}</x-ui.button>
        </div>
    </form>
</x-layouts.app>
