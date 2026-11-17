<x-layouts.app title="Suppliers" :breadcrumbs="['Setup' => null, 'Suppliers' => null]">
    <x-ui.page-header title="Suppliers" description="Vendors that supply devices or repair them.">
        <x-ui.button :href="route('suppliers.create')" icon="plus" @click.prevent="$dispatch('open-supplier-modal', { mode: 'create' })">New supplier</x-ui.button>
    </x-ui.page-header>

    <x-ui.table :paginator="$suppliers">
        <x-slot:toolbar>
            <form method="GET" class="flex max-w-md gap-2">
                <input type="search" name="search" value="{{ $search }}" maxlength="100" placeholder="Search supplier or contact" class="form-control" aria-label="Search suppliers">
                <x-ui.button type="submit" variant="secondary" icon="search">Search</x-ui.button>
            </form>
        </x-slot:toolbar>
        <thead><tr><th>Supplier</th><th>Contact person</th><th>Phone</th><th>Email</th><th>Status</th><th class="w-20 text-center">Action</th></tr></thead>
        <tbody class="divide-y divide-slate-100">
            @forelse ($suppliers as $supplier)
                <tr>
                    <td><p class="font-semibold text-ink-900">{{ $supplier->name }}</p><p class="text-xs text-slate-500">{{ $supplier->address }}</p></td>
                    <td>{{ $supplier->contact_person ?: '—' }}</td>
                    <td class="text-xs">{{ $supplier->phone ?: '—' }}</td>
                    <td class="text-xs">{{ $supplier->email ?: '—' }}</td>
                    <td><x-ui.badge :tone="$supplier->is_active ? 'green' : 'slate'">{{ $supplier->is_active ? 'Active' : 'Inactive' }}</x-ui.badge></td>
                    <td class="text-center">
                        <form id="sup-del-{{ $supplier->id }}" method="POST" action="{{ route('suppliers.destroy', $supplier) }}" class="hidden">@csrf @method('DELETE')</form>
                        <x-ui.row-actions :label="'Actions for '.$supplier->name">
                            <x-ui.menu-item :href="route('suppliers.edit', $supplier)" icon="pencil"
                                            @click.prevent="$dispatch('open-supplier-modal', { mode: 'edit', url: '{{ route('suppliers.edit', $supplier) }}' })">Edit</x-ui.menu-item>
                            <div class="my-1 border-t border-slate-100"></div>
                            <x-ui.menu-item icon="trash" :danger="true"
                                            @click="$dispatch('confirm', { title: 'Delete {{ addslashes($supplier->name) }}?', message: 'Suppliers used by devices or repairs can only be deactivated.', confirmLabel: 'Delete', form: document.getElementById('sup-del-{{ $supplier->id }}') })">Delete</x-ui.menu-item>
                        </x-ui.row-actions>
                    </td>
                </tr>
            @empty
                <tr><td colspan="6">
                    <x-ui.empty-state icon="truck" title="No suppliers yet" description="Add the vendors you buy devices from.">
                        <x-ui.button :href="route('suppliers.create')" icon="plus" size="sm" @click.prevent="$dispatch('open-supplier-modal', { mode: 'create' })">New supplier</x-ui.button>
                    </x-ui.empty-state>
                </td></tr>
            @endforelse
        </tbody>
    </x-ui.table>

    <x-crud-modal name="supplier" :store-url="route('suppliers.store')" create-title="New supplier" icon="truck"
                  :defaults="['name' => '', 'contact_person' => '', 'phone' => '', 'email' => '', 'address' => '', 'is_active' => true]">
        <x-crud.input name="name" label="Supplier name" :required="true" maxlength="150" :wide="true" />
        <x-crud.input name="contact_person" label="Contact person" maxlength="150" />
        <x-crud.input name="phone" label="Phone" maxlength="30" />
        <x-crud.input name="email" label="Email" type="email" maxlength="150" />
        <x-crud.input name="address" label="Address" maxlength="255" />
        <x-crud.checkbox name="is_active" label="Active" />
    </x-crud-modal>
</x-layouts.app>
