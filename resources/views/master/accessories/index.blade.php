<x-layouts.app title="Accessories" :breadcrumbs="['Setup' => null, 'Accessories' => null]">
    <x-ui.page-header title="Accessories" description="Items handed over together with a device (charger, cables …). Returned and missing accessories are recorded on takeover.">
        <x-ui.button icon="plus" @click="$dispatch('open-accessory-modal', { mode: 'create' })">New accessory</x-ui.button>
    </x-ui.page-header>

    <x-ui.table>
        <thead><tr><th>Accessory</th><th class="text-right">Times handed over</th><th>Status</th><th class="w-20 text-center">Action</th></tr></thead>
        <tbody class="divide-y divide-slate-100">
            @forelse ($accessories as $accessory)
                <tr>
                    <td class="font-semibold text-ink-900">{{ $accessory->name }}</td>
                    <td class="text-right num">{{ $usage[$accessory->id] ?? 0 }}</td>
                    <td><x-ui.badge :tone="$accessory->is_active ? 'green' : 'slate'">{{ $accessory->is_active ? 'Active' : 'Inactive' }}</x-ui.badge></td>
                    <td class="text-center">
                        <form id="acc-del-{{ $accessory->id }}" method="POST" action="{{ route('accessories.destroy', $accessory) }}" class="hidden">@csrf @method('DELETE')</form>
                        <x-ui.row-actions :label="'Actions for '.$accessory->name">
                            <x-ui.menu-item icon="pencil"
                                            @click="$dispatch('open-accessory-modal', { mode: 'edit', url: '{{ route('accessories.edit', $accessory) }}' })">Edit</x-ui.menu-item>
                            <div class="my-1 border-t border-slate-100"></div>
                            <x-ui.menu-item icon="trash" :danger="true"
                                            @click="$dispatch('confirm', { title: 'Delete {{ addslashes($accessory->name) }}?', message: 'Accessories already handed over can only be deactivated.', confirmLabel: 'Delete', form: document.getElementById('acc-del-{{ $accessory->id }}') })">Delete</x-ui.menu-item>
                        </x-ui.row-actions>
                    </td>
                </tr>
            @empty
                <tr><td colspan="4">
                    <x-ui.empty-state icon="plug" title="No accessories yet" description="Add chargers, cables and other items that go with devices.">
                        <x-ui.button icon="plus" size="sm" @click="$dispatch('open-accessory-modal', { mode: 'create' })">New accessory</x-ui.button>
                    </x-ui.empty-state>
                </td></tr>
            @endforelse
        </tbody>
    </x-ui.table>

    <x-crud-modal name="accessory" :store-url="route('accessories.store')" create-title="New accessory" icon="plug" size="max-w-lg"
                  :defaults="['name' => '', 'is_active' => true]">
        <x-crud.input name="name" label="Name" :required="true" maxlength="100" :wide="true" placeholder="e.g. Charger / Power Adapter" />
        <x-crud.checkbox name="is_active" label="Active" description="Inactive accessories are not offered on new handovers." />
    </x-crud-modal>
</x-layouts.app>
