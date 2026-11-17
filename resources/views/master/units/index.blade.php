@php $canCreate = auth()->user()->can('create', App\Models\Unit::class); @endphp
<x-layouts.app title="Units" :breadcrumbs="['Setup' => null, 'Units' => null]">
    <x-ui.page-header title="Units" description="Head offices, units and factories. Unit-level users only see data from their units.">
        @if ($canCreate)
            <x-ui.button :href="route('units.create')" icon="plus" @click.prevent="$dispatch('open-unit-modal', { mode: 'create' })">New unit</x-ui.button>
        @endif
    </x-ui.page-header>

    <div data-search-scope>
    @if ($units->isNotEmpty())
        <div class="mb-4 flex justify-end"><x-ui.table-search /></div>
    @endif
    @forelse ($units as $orgName => $orgUnits)
        <x-ui.card :title="$orgName" :padding="false" class="mb-6 overflow-hidden" data-search-group>
            <div class="table-scroll overflow-auto">
                <table class="data-table">
                    <thead><tr><th>Unit</th><th>Code</th><th>Type</th><th>Address</th><th>Status</th><th class="w-20 text-center">Action</th></tr></thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach ($orgUnits as $unit)
                            <tr>
                                <td class="font-semibold text-ink-900">{{ $unit->name }}</td>
                                <td class="font-mono text-xs">{{ $unit->code }}</td>
                                <td><x-ui.badge>{{ $unit->type->label() }}</x-ui.badge></td>
                                <td class="text-xs text-slate-600">{{ $unit->address ?: '—' }}</td>
                                <td><x-ui.badge :tone="$unit->is_active ? 'green' : 'slate'">{{ $unit->is_active ? 'Active' : 'Inactive' }}</x-ui.badge></td>
                                <td class="text-center">
                                    @can('update', $unit)
                                        <x-ui.row-actions :label="'Actions for '.$unit->name">
                                            <x-ui.menu-item :href="route('units.edit', $unit)" icon="pencil"
                                                            @click.prevent="$dispatch('open-unit-modal', { mode: 'edit', url: '{{ route('units.edit', $unit) }}' })">Edit</x-ui.menu-item>
                                            <x-ui.menu-item :href="route('employees.index', ['unit' => $unit->id])" icon="id-card">View employees</x-ui.menu-item>
                                            <x-ui.menu-item :href="route('devices.index', ['unit' => $unit->id])" icon="cpu">View devices</x-ui.menu-item>
                                        </x-ui.row-actions>
                                    @endcan
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </x-ui.card>
    @empty
        <x-ui.card><x-ui.empty-state icon="factory" title="No units yet" /></x-ui.card>
    @endforelse
    </div>

    @if ($canCreate)
        <x-crud-modal name="unit" :store-url="route('units.store')" create-title="New unit" icon="factory"
                      :defaults="['organization_id' => $organizations->count() === 1 ? (string) $organizations->first()->id : '', 'code' => '', 'name' => '', 'type' => 'unit', 'address' => '', 'is_active' => true]">
            <x-crud.select name="organization_id" label="Organization" :required="true" placeholder="— Select —" :create-only="true" edit-text="meta.organization"
                           :options="$organizations->pluck('name', 'id')" :wide="true" />
            <x-crud.input name="code" label="Code" :required="true" maxlength="20" hint="Unique within the organization, e.g. F1." class="form-control uppercase" />
            <x-crud.input name="name" label="Name" :required="true" maxlength="150" />
            <x-crud.select name="type" label="Type" :required="true" :options="$types" />
            <x-crud.input name="address" label="Address" maxlength="255" />
            <x-crud.checkbox name="is_active" label="Active" description="Inactive units can't receive new employees or devices." />
        </x-crud-modal>
    @endif
</x-layouts.app>
