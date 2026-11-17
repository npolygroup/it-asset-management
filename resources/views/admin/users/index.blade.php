<x-layouts.app title="Users" :breadcrumbs="['Administration' => null, 'Users' => null]">
    <x-ui.page-header title="Users" description="System accounts, their roles and the units they can access.">
        @can('create', App\Models\User::class)
            <x-ui.button :href="route('admin.users.create')" icon="plus">New user</x-ui.button>
        @endcan
    </x-ui.page-header>

    <x-ui.table :paginator="$users">
        <x-slot:toolbar>
            <form method="GET" class="grid gap-3 sm:grid-cols-2 lg:grid-cols-[2fr_1fr_1fr_1fr_auto]">
                <div class="relative">
                    <x-icon name="search" class="pointer-events-none absolute top-2.5 left-3 size-4 text-slate-400" />
                    <input type="search" name="search" value="{{ $filters['search'] ?? '' }}" maxlength="100"
                           placeholder="Search name, username or email" class="form-control pl-9" aria-label="Search users">
                </div>
                <x-ui.select name="role" :options="$roles->pluck('label', 'name')" :selected="$filters['role'] ?? null" placeholder="All roles" aria-label="Role" />
                <x-ui.select name="unit" :options="$units->mapWithKeys(fn ($u) => [$u->id => $u->name.' · '.$u->organization->code])" :selected="$filters['unit'] ?? null" placeholder="All units" aria-label="Unit" />
                <x-ui.select name="status" :options="['active' => 'Active', 'inactive' => 'Inactive']" :selected="$filters['status'] ?? null" placeholder="Any status" aria-label="Status" />
                <div class="flex gap-2">
                    <x-ui.button type="submit" variant="secondary" icon="filter">Filter</x-ui.button>
                    @if (array_filter($filters))
                        <x-ui.button variant="ghost" :href="route('admin.users.index')">Reset</x-ui.button>
                    @endif
                </div>
            </form>
        </x-slot:toolbar>

        <thead>
            <tr>
                <th>User</th>
                <th>Role</th>
                <th>Access</th>
                <th>Last login</th>
                <th>Status</th>
                <th class="w-20 text-center">Action</th>
            </tr>
        </thead>
        <tbody class="divide-y divide-slate-100">
            @forelse ($users as $user)
                <tr>
                    <td>
                        <a href="{{ route('admin.users.show', $user) }}" class="font-semibold text-slate-900 hover:text-brand-700">{{ $user->name }}</a>
                        <p class="text-xs text-slate-500">{{ $user->username }} · {{ $user->email }}</p>
                    </td>
                    <td>
                        <div class="flex flex-wrap gap-1">
                            @forelse ($user->roles->sortByDesc('level') as $role)
                                <x-ui.badge tone="brand">{{ $role->label }}</x-ui.badge>
                            @empty
                                <span class="text-xs text-slate-400">None</span>
                            @endforelse
                        </div>
                    </td>
                    <td class="text-xs text-slate-600">
                        @if ($user->roles->contains('name', config('itams.super_admin_role')))
                            All organizations
                        @else
                            @foreach ($user->organizations as $org)
                                <span class="block">{{ $org->name }} <span class="text-slate-400">(all units)</span></span>
                            @endforeach
                            @foreach ($user->units->take(3) as $unit)
                                <span class="block">{{ $unit->name }} <span class="text-slate-400">· {{ $unit->organization->code }}</span></span>
                            @endforeach
                            @if ($user->units->count() > 3)<span class="text-slate-400">+{{ $user->units->count() - 3 }} more</span>@endif
                            @if ($user->organizations->isEmpty() && $user->units->isEmpty())<span class="text-slate-400">No access</span>@endif
                        @endif
                    </td>
                    <td class="text-xs whitespace-nowrap text-slate-500">{{ $user->last_login_at?->diffForHumans() ?? 'Never' }}</td>
                    <td>
                        <x-ui.badge :tone="$user->is_active ? 'green' : 'slate'">{{ $user->is_active ? 'Active' : 'Inactive' }}</x-ui.badge>
                        @if ($user->must_change_password)<x-ui.badge tone="amber" class="ml-1">Temp password</x-ui.badge>@endif
                    </td>
                    <td class="text-center">
                        @can("resetPassword", $user)
                            <form id="user-reset-{{ $user->id }}" method="POST" action="{{ route("admin.users.reset-password", $user) }}" class="hidden">@csrf</form>
                        @endcan
                        @can("toggleStatus", $user)
                            <form id="user-status-{{ $user->id }}" method="POST" action="{{ route("admin.users.status", $user) }}" class="hidden">@csrf @method("PATCH")</form>
                        @endcan
                        <x-ui.row-actions :label="'Actions for '.$user->name">
                            <x-ui.menu-item :href="route('admin.users.show', $user)" icon="eye">View</x-ui.menu-item>
                            @can("update", $user)
                                <x-ui.menu-item :href="route('admin.users.edit', $user)" icon="pencil">Edit</x-ui.menu-item>
                            @endcan
                            @if (auth()->user()->can("resetPassword", $user) || auth()->user()->can("toggleStatus", $user))
                                <div class="my-1 border-t border-slate-100"></div>
                            @endif
                            @can("resetPassword", $user)
                                <x-ui.menu-item icon="key"
                                                @click="$dispatch('confirm', { title: 'Reset password for {{ addslashes($user->name) }}?', message: 'A new temporary password is generated and the user is signed out everywhere.', confirmLabel: 'Reset password', tone: 'brand', form: document.getElementById('user-reset-{{ $user->id }}') })">Reset password</x-ui.menu-item>
                            @endcan
                            @can("toggleStatus", $user)
                                <x-ui.menu-item icon="power" :danger="$user->is_active"
                                                @click="$dispatch('confirm', { title: '{{ $user->is_active ? 'Deactivate' : 'Activate' }} {{ addslashes($user->name) }}?', message: '{{ $user->is_active ? 'The user is signed out and cannot sign in until reactivated.' : 'The user will be able to sign in again.' }}', confirmLabel: '{{ $user->is_active ? 'Deactivate' : 'Activate' }}', tone: '{{ $user->is_active ? 'danger' : 'brand' }}', form: document.getElementById('user-status-{{ $user->id }}') })">{{ $user->is_active ? 'Deactivate' : 'Activate' }}</x-ui.menu-item>
                            @endcan
                        </x-ui.row-actions>
                    </td>
                </tr>
            @empty
                <tr><td colspan="6"><x-ui.empty-state icon="users" title="No users found" description="Try a different search or filter." /></td></tr>
            @endforelse
        </tbody>
    </x-ui.table>
</x-layouts.app>
