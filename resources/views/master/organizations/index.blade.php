@php $canCreate = auth()->user()->can('create', App\Models\Organization::class); @endphp
<x-layouts.app title="Organizations" :breadcrumbs="['Setup' => null, 'Organizations' => null]">
    <x-ui.page-header title="Organizations" description="Companies in the group. Every asset, unit and employee belongs to one.">
        @if ($canCreate)
            <x-ui.button :href="route('organizations.create')" icon="plus" @click.prevent="$dispatch('open-organization-modal', { mode: 'create' })">New organization</x-ui.button>
        @endif
    </x-ui.page-header>

    <x-ui.table>
        <thead><tr><th>Organization</th><th>Code</th><th class="text-right">Units</th><th class="text-right">Departments</th><th>Contact</th><th>Status</th><th class="w-20 text-center">Action</th></tr></thead>
        <tbody class="divide-y divide-slate-100">
            @forelse ($organizations as $org)
                <tr>
                    <td>
                        <div class="flex items-center gap-3">
                            @if ($org->logoUrl())
                                <img src="{{ $org->logoUrl() }}" alt="" class="size-9 rounded border border-slate-200 bg-white object-contain p-0.5">
                            @else
                                <span class="flex size-9 items-center justify-center rounded bg-brand-50 text-brand-600 ring-1 ring-brand-100"><x-icon name="building" class="size-4" /></span>
                            @endif
                            <div>
                                <p class="font-semibold text-ink-900">{{ $org->name }}</p>
                                @if ($org->short_name)<p class="text-xs text-slate-500">{{ $org->short_name }}</p>@endif
                            </div>
                        </div>
                    </td>
                    <td class="font-mono text-xs">{{ $org->code }}</td>
                    <td class="text-right num">{{ $org->units_count }}</td>
                    <td class="text-right num">{{ $org->departments_count }}</td>
                    <td class="text-xs text-slate-600">{{ $org->phone }}@if($org->phone && $org->email)<br>@endif{{ $org->email }}</td>
                    <td><x-ui.badge :tone="$org->is_active ? 'green' : 'slate'">{{ $org->is_active ? 'Active' : 'Inactive' }}</x-ui.badge></td>
                    <td class="text-center">
                        @can('update', $org)
                            <x-ui.row-actions :label="'Actions for '.$org->name">
                                <x-ui.menu-item :href="route('organizations.edit', $org)" icon="pencil"
                                                @click.prevent="$dispatch('open-organization-modal', { mode: 'edit', url: '{{ route('organizations.edit', $org) }}' })">Edit</x-ui.menu-item>
                                <x-ui.menu-item :href="route('units.index')" icon="factory">View units</x-ui.menu-item>
                            </x-ui.row-actions>
                        @endcan
                    </td>
                </tr>
            @empty
                <tr><td colspan="7"><x-ui.empty-state icon="building" title="No organizations yet" /></td></tr>
            @endforelse
        </tbody>
    </x-ui.table>

    @if ($canCreate)
        <x-crud-modal name="organization" :store-url="route('organizations.store')" create-title="New organization" icon="building" :multipart="true"
                      :defaults="['code' => '', 'name' => '', 'short_name' => '', 'address' => '', 'phone' => '', 'email' => '', 'is_active' => true]"
                      subtitle="The code is used in asset IDs, e.g. 110-LAP-000001.">
            <x-crud.input name="code" label="Code" :required="true" maxlength="20" class="form-control uppercase" />
            <x-crud.input name="name" label="Name" :required="true" maxlength="150" />
            <x-crud.input name="short_name" label="Short name" maxlength="50" />
            <x-crud.input name="phone" label="Phone" maxlength="30" />
            <x-crud.input name="email" label="Email" type="email" maxlength="150" />
            <x-crud.input name="address" label="Address" maxlength="255" />
            <div class="sm:col-span-2">
                <label class="form-label" for="cm_logo">Logo <span class="font-normal text-slate-400">(printed on handover and takeover forms)</span></label>
                <div class="flex items-center gap-4">
                    <template x-if="meta.logo_url"><img :src="meta.logo_url" alt="Current logo" class="h-12 rounded border border-slate-200 bg-white object-contain p-1"></template>
                    <input id="cm_logo" type="file" name="logo" accept="image/png,image/jpeg"
                           class="block w-full text-sm text-slate-600 file:mr-3 file:rounded-md file:border-0 file:bg-ink-50 file:px-3 file:py-2 file:text-sm file:font-medium file:text-ink-800">
                </div>
                <p class="form-error" x-show="errors.logo" x-text="errors.logo"></p>
                <p class="form-hint" x-show="!errors.logo">PNG or JPG, up to 1 MB.</p>
            </div>
            <x-crud.checkbox name="is_active" label="Active" description="Inactive organizations can't be chosen for new records. History is kept." />
        </x-crud-modal>
    @endif
</x-layouts.app>
