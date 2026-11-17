<x-layouts.app title="Roles & Permissions" :breadcrumbs="['Administration' => null, 'Roles & Permissions' => null]">
    <x-ui.page-header title="Roles & Permissions" description="Higher-level roles can manage users and roles ranked below them.">
        @can('create', App\Models\Role::class)
            <x-ui.button :href="route('admin.roles.create')" icon="plus">New role</x-ui.button>
        @endcan
    </x-ui.page-header>

    <x-ui.table>
        <thead>
            <tr><th>Role</th><th>Level</th><th>Permissions</th><th>Users</th><th>Type</th><th class="text-right"><span class="sr-only">Actions</span></th></tr>
        </thead>
        <tbody class="divide-y divide-slate-100">
            @foreach ($roles as $role)
                <tr>
                    <td>
                        <p class="font-semibold text-slate-900">{{ $role->label }}</p>
                        <p class="text-xs text-slate-500">{{ $role->description }}</p>
                    </td>
                    <td class="tabular-nums">{{ $role->level }}</td>
                    <td class="tabular-nums">{{ $role->permissions_count }}</td>
                    <td class="tabular-nums">{{ $role->users_count }}</td>
                    <td><x-ui.badge :tone="$role->is_system ? 'slate' : 'brand'">{{ $role->is_system ? 'System' : 'Custom' }}</x-ui.badge></td>
                    <td class="text-right whitespace-nowrap">
                        @can('update', $role)
                            <x-ui.button variant="ghost" size="sm" :href="route('admin.roles.edit', $role)" icon="pencil">Edit</x-ui.button>
                        @endcan
                        @can('delete', $role)
                            <x-ui.confirm-form :action="route('admin.roles.destroy', $role)" method="DELETE" variant="ghost" size="sm" icon="trash"
                                               title="Delete role?" confirmLabel="Delete" :message="'Delete the role '.$role->label.'? This cannot be undone.'">
                                Delete
                            </x-ui.confirm-form>
                        @endcan
                    </td>
                </tr>
            @endforeach
        </tbody>
    </x-ui.table>
</x-layouts.app>
