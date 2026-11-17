<x-layouts.app title="Device categories" :breadcrumbs="['Setup' => null, 'Device categories' => null]">
    <x-ui.page-header title="Device categories" description="Serialized items are tracked one by one with an asset ID. Quantity items are handed over from stock by count.">
        <x-ui.button :href="route('device-categories.create')" icon="plus" @click.prevent="$dispatch('open-category-modal', { mode: 'create' })">New category</x-ui.button>
    </x-ui.page-header>

    <x-ui.table>
        <thead><tr><th>Category</th><th>Code</th><th>Tracking</th><th>Specs</th><th class="text-right">Devices</th><th class="text-right">Order</th><th>Status</th><th class="w-20 text-center">Action</th></tr></thead>
        <tbody class="divide-y divide-slate-100">
            @foreach ($categories as $category)
                <tr>
                    <td class="font-semibold text-ink-900">{{ $category->name }}</td>
                    <td class="font-mono text-xs">{{ $category->code }}</td>
                    <td><x-ui.badge :tone="$category->is_serialized ? 'brand' : 'amber'">{{ $category->is_serialized ? 'Serialized' : 'Quantity' }}</x-ui.badge></td>
                    <td class="text-xs text-slate-600">{{ $category->has_specs ? 'CPU / RAM / storage / OS' : '—' }}</td>
                    <td class="text-right num">{{ $category->devices_count }}</td>
                    <td class="text-right text-xs text-slate-500 num">{{ $category->sort_order }}</td>
                    <td><x-ui.badge :tone="$category->is_active ? 'green' : 'slate'">{{ $category->is_active ? 'Active' : 'Inactive' }}</x-ui.badge></td>
                    <td class="text-center">
                        <form id="cat-del-{{ $category->id }}" method="POST" action="{{ route('device-categories.destroy', $category) }}" class="hidden">@csrf @method('DELETE')</form>
                        <x-ui.row-actions :label="'Actions for '.$category->name">
                            <x-ui.menu-item :href="route('device-categories.edit', $category)" icon="pencil"
                                            @click.prevent="$dispatch('open-category-modal', { mode: 'edit', url: '{{ route('device-categories.edit', $category) }}' })">Edit</x-ui.menu-item>
                            @if ($category->is_serialized)
                                <x-ui.menu-item :href="route('devices.index', ['category' => $category->id])" icon="cpu">View devices</x-ui.menu-item>
                            @else
                                <x-ui.menu-item :href="route('stock.index')" icon="box">View stock</x-ui.menu-item>
                            @endif
                            <div class="my-1 border-t border-slate-100"></div>
                            <x-ui.menu-item icon="trash" :danger="true"
                                            @click="$dispatch('confirm', { title: 'Delete {{ addslashes($category->name) }}?', message: 'Categories in use can only be deactivated.', confirmLabel: 'Delete', form: document.getElementById('cat-del-{{ $category->id }}') })">Delete</x-ui.menu-item>
                        </x-ui.row-actions>
                    </td>
                </tr>
            @endforeach
        </tbody>
    </x-ui.table>

    <x-crud-modal name="category" :store-url="route('device-categories.store')" create-title="New device category" icon="tag"
                  :defaults="['code' => '', 'name' => '', 'is_serialized' => true, 'has_specs' => false, 'sort_order' => $nextSort, 'is_active' => true]">
        <x-crud.input name="code" label="Code" :required="true" minlength="2" maxlength="10" hint="Asset ID prefix, e.g. LAP." class="form-control uppercase" />
        <x-crud.input name="name" label="Name" :required="true" maxlength="100" />
        <x-crud.input name="sort_order" label="Sort order" type="number" min="0" max="65535" />
        <div class="hidden sm:block"></div>
        <x-crud.checkbox name="is_serialized" label="Serialized (tracked individually)" disabled-when="editing && meta.in_use"
                         description="Each item gets an asset ID and its own status. Untick for quantity items such as bags or pen drives, which are tracked as stock.">
            <span class="block text-xs text-amber-700" x-show="editing && meta.in_use">Locked: this category is already in use.</span>
        </x-crud.checkbox>
        <x-crud.checkbox name="has_specs" label="Has hardware specifications" description="Shows processor, RAM, storage and OS fields on devices." />
        <x-crud.checkbox name="is_active" label="Active" />
    </x-crud-modal>
</x-layouts.app>
