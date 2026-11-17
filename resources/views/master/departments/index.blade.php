@php $canCreate = auth()->user()->can('create', App\Models\Department::class); @endphp
<x-layouts.app title="Departments" :breadcrumbs="['Setup' => null, 'Departments' => null]">
    <x-ui.page-header title="Departments" description="Departments are shared by all units of an organization.">
        @if ($canCreate)
            <x-ui.button :href="route('departments.create')" icon="plus" @click.prevent="$dispatch('open-department-modal', { mode: 'create' })">New department</x-ui.button>
        @endif
    </x-ui.page-header>

    <div data-search-scope>
    @if ($departments->isNotEmpty())
        <div class="mb-4 flex justify-end"><x-ui.table-search /></div>
    @endif
    @forelse ($departments as $orgName => $orgDepartments)
        <x-ui.card :title="$orgName" :padding="false" class="mb-6 overflow-hidden" data-search-group>
            <div class="table-scroll overflow-auto">
                <table class="data-table">
                    <thead><tr><th>Department</th><th>Code</th><th class="text-right">Employees</th><th>Status</th><th class="w-20 text-center">Action</th></tr></thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach ($orgDepartments as $department)
                            <tr>
                                <td class="font-semibold text-ink-900">{{ $department->name }}</td>
                                <td class="font-mono text-xs">{{ $department->code }}</td>
                                <td class="text-right num">{{ $department->employees_count }}</td>
                                <td><x-ui.badge :tone="$department->is_active ? 'green' : 'slate'">{{ $department->is_active ? 'Active' : 'Inactive' }}</x-ui.badge></td>
                                <td class="text-center">
                                    @can('update', $department)
                                        <form id="dept-del-{{ $department->id }}" method="POST" action="{{ route('departments.destroy', $department) }}" class="hidden">@csrf @method('DELETE')</form>
                                        <x-ui.row-actions :label="'Actions for '.$department->name">
                                            <x-ui.menu-item :href="route('departments.edit', $department)" icon="pencil"
                                                            @click.prevent="$dispatch('open-department-modal', { mode: 'edit', url: '{{ route('departments.edit', $department) }}' })">Edit</x-ui.menu-item>
                                            <x-ui.menu-item :href="route('employees.index', ['department' => $department->id])" icon="id-card">View employees</x-ui.menu-item>
                                            <div class="my-1 border-t border-slate-100"></div>
                                            <x-ui.menu-item icon="trash" :danger="true"
                                                            @click="$dispatch('confirm', { title: 'Delete {{ addslashes($department->name) }}?', message: 'Departments used by employees or devices can only be deactivated.', confirmLabel: 'Delete', form: document.getElementById('dept-del-{{ $department->id }}') })">Delete</x-ui.menu-item>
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
        <x-ui.card><x-ui.empty-state icon="layers" title="No departments yet" /></x-ui.card>
    @endforelse
    </div>

    @if ($canCreate)
        <x-crud-modal name="department" :store-url="route('departments.store')" create-title="New department" icon="layers"
                      :defaults="['organization_id' => $organizations->count() === 1 ? (string) $organizations->first()->id : '', 'code' => '', 'name' => '', 'is_active' => true]">
            <x-crud.select name="organization_id" label="Organization" :required="true" placeholder="— Select —" :create-only="true" edit-text="meta.organization"
                           :options="$organizations->pluck('name', 'id')" :wide="true" />
            <x-crud.input name="code" label="Code" :required="true" maxlength="20" class="form-control uppercase" />
            <x-crud.input name="name" label="Name" :required="true" maxlength="150" />
            <x-crud.checkbox name="is_active" label="Active" />
        </x-crud-modal>
    @endif
</x-layouts.app>
