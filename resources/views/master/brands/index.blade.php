<x-layouts.app title="Brands" :breadcrumbs="['Setup' => null, 'Brands' => null]">
    <x-ui.page-header title="Brands" description="Device manufacturers shown in the Brand dropdown when registering a device.">
        <x-ui.button :href="route('brands.create')" icon="plus" @click.prevent="$dispatch('open-brand-modal', { mode: 'create' })">New brand</x-ui.button>
    </x-ui.page-header>

    <x-ui.table :paginator="$brands">
        <x-slot:toolbar>
            <form method="GET" class="flex max-w-md gap-2">
                <input type="search" name="search" value="{{ $search }}" maxlength="100" placeholder="Search brand" class="form-control" aria-label="Search brands">
                <x-ui.button type="submit" variant="secondary" icon="search">Search</x-ui.button>
            </form>
        </x-slot:toolbar>
        <thead><tr><th>Brand</th><th class="text-right">Devices</th><th>Status</th><th class="w-20 text-center">Action</th></tr></thead>
        <tbody class="divide-y divide-slate-100">
            @forelse ($brands as $brand)
                <tr>
                    <td class="font-semibold text-ink-900">{{ $brand->name }}</td>
                    <td class="text-right tabular-nums">{{ number_format($brand->devices_count) }}</td>
                    <td><x-ui.badge :tone="$brand->is_active ? 'green' : 'slate'">{{ $brand->is_active ? 'Active' : 'Inactive' }}</x-ui.badge></td>
                    <td class="text-center">
                        <form id="brand-del-{{ $brand->id }}" method="POST" action="{{ route('brands.destroy', $brand) }}" class="hidden">@csrf @method('DELETE')</form>
                        <x-ui.row-actions :label="'Actions for '.$brand->name">
                            <x-ui.menu-item :href="route('brands.edit', $brand)" icon="pencil"
                                            @click.prevent="$dispatch('open-brand-modal', { mode: 'edit', url: '{{ route('brands.edit', $brand) }}' })">Edit</x-ui.menu-item>
                            <div class="my-1 border-t border-slate-100"></div>
                            <x-ui.menu-item icon="trash" :danger="true"
                                            @click="$dispatch('confirm', { title: 'Delete {{ addslashes($brand->name) }}?', message: 'Brands used by devices can only be deactivated.', confirmLabel: 'Delete', form: document.getElementById('brand-del-{{ $brand->id }}') })">Delete</x-ui.menu-item>
                        </x-ui.row-actions>
                    </td>
                </tr>
            @empty
                <tr><td colspan="4">
                    <x-ui.empty-state icon="cpu" title="No brands yet" description="Add the manufacturers of your devices, e.g. Dell, HP, Lenovo.">
                        <x-ui.button :href="route('brands.create')" icon="plus" size="sm" @click.prevent="$dispatch('open-brand-modal', { mode: 'create' })">New brand</x-ui.button>
                    </x-ui.empty-state>
                </td></tr>
            @endforelse
        </tbody>
    </x-ui.table>

    <x-crud-modal name="brand" :store-url="route('brands.store')" create-title="New brand" icon="cpu"
                  :defaults="['name' => '', 'is_active' => true]">
        <x-crud.input name="name" label="Brand name" :required="true" maxlength="100" :wide="true" />
        <x-crud.checkbox name="is_active" label="Active" />
    </x-crud-modal>
</x-layouts.app>
