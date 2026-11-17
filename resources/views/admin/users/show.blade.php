<x-layouts.app :title="$user->name" :breadcrumbs="['Users' => route('admin.users.index'), $user->name => null]">
    <x-ui.page-header :title="$user->name" :description="$user->username.' · '.$user->email">
        @can('resetPassword', $user)
            <x-ui.confirm-form :action="route('admin.users.reset-password', $user)" icon="key" tone="brand"
                               title="Reset password?" confirmLabel="Reset password"
                               message="A new temporary password will be generated and the user will be signed out everywhere.">
                Reset password
            </x-ui.confirm-form>
        @endcan
        @can('toggleStatus', $user)
            <x-ui.confirm-form :action="route('admin.users.status', $user)" method="PATCH" icon="power"
                               :tone="$user->is_active ? 'danger' : 'brand'"
                               :title="$user->is_active ? 'Deactivate user?' : 'Activate user?'"
                               :confirmLabel="$user->is_active ? 'Deactivate' : 'Activate'"
                               :message="$user->is_active ? 'The user will be signed out and cannot sign in until reactivated.' : 'The user will be able to sign in again.'">
                {{ $user->is_active ? 'Deactivate' : 'Activate' }}
            </x-ui.confirm-form>
        @endcan
        @can('update', $user)
            <x-ui.button :href="route('admin.users.edit', $user)" icon="pencil">Edit</x-ui.button>
        @endcan
    </x-ui.page-header>

    @if (session('temporary_password'))
        <x-ui.alert type="warning" title="Temporary password — shown only once" class="mb-6">
            <div class="mt-2 flex flex-wrap items-center gap-3" x-data="{ copied: false }">
                <code class="rounded border border-amber-300 bg-white px-3 py-1.5 font-mono text-base text-slate-900 select-all">{{ session('temporary_password') }}</code>
                <x-ui.button variant="secondary" size="sm" icon="copy"
                             @click="navigator.clipboard.writeText(@js(session('temporary_password'))); copied = true">
                    <span x-text="copied ? 'Copied' : 'Copy'">Copy</span>
                </x-ui.button>
            </div>
            <p class="mt-2 text-xs">Give it to the user through a secure channel. They must change it at first sign-in.</p>
        </x-ui.alert>
    @endif

    <div class="grid gap-6 lg:grid-cols-3">
        <x-ui.card title="Account" class="lg:col-span-1">
            <dl class="space-y-3 text-sm">
                @php
                    $rows = [
                        'Status' => null,
                        'Linked employee' => $user->employee ? $user->employee->employee_code.' · '.$user->employee->name : '—',
                        'Last login' => $user->last_login_at ? $user->last_login_at->format('d M Y, H:i').' from '.$user->last_login_ip : 'Never',
                        'Password changed' => $user->password_changed_at?->format('d M Y, H:i') ?? 'Not yet',
                        'Created' => $user->created_at->format('d M Y').($user->creator ? ' by '.$user->creator->name : ''),
                    ];
                @endphp
                @foreach ($rows as $label => $value)
                    <div class="flex justify-between gap-4">
                        <dt class="text-slate-500">{{ $label }}</dt>
                        <dd class="text-right text-slate-800">
                            @if ($label === 'Status')
                                <x-ui.badge :tone="$user->is_active ? 'green' : 'slate'">{{ $user->is_active ? 'Active' : 'Inactive' }}</x-ui.badge>
                                @if ($user->must_change_password)<x-ui.badge tone="amber">Must change password</x-ui.badge>@endif
                            @else
                                {{ $value }}
                            @endif
                        </dd>
                    </div>
                @endforeach
            </dl>
        </x-ui.card>

        <x-ui.card title="Roles & access" class="lg:col-span-2">
            <div class="flex flex-wrap gap-1.5">
                @forelse ($user->roles->sortByDesc('level') as $role)
                    <x-ui.badge tone="brand">{{ $role->label }}</x-ui.badge>
                @empty
                    <span class="text-sm text-slate-500">No role assigned.</span>
                @endforelse
            </div>
            <div class="mt-5 grid gap-5 border-t border-slate-100 pt-4 sm:grid-cols-2">
                <div>
                    <p class="form-label">Organizations (all units)</p>
                    <ul class="space-y-1 text-sm text-slate-700">
                        @if ($user->isSuperAdmin())
                            <li>All organizations</li>
                        @else
                            @forelse ($user->organizations as $org)<li>{{ $org->name }}</li>@empty<li class="text-slate-400">None</li>@endforelse
                        @endif
                    </ul>
                </div>
                <div>
                    <p class="form-label">Units</p>
                    <ul class="space-y-1 text-sm text-slate-700">
                        @forelse ($user->units as $unit)
                            <li>{{ $unit->name }} <span class="text-slate-400">· {{ $unit->organization->name }}</span></li>
                        @empty
                            <li class="text-slate-400">None</li>
                        @endforelse
                    </ul>
                </div>
            </div>
        </x-ui.card>
    </div>

    <x-ui.card title="Login history" description="Last 20 sign-in events." class="mt-6" :padding="false" data-search-scope>
        <x-slot:actions><x-ui.table-search class="sm:w-60" /></x-slot:actions>
        @if ($logins->isEmpty())
            <x-ui.empty-state icon="clock" title="No sign-in activity yet" />
        @else
            <div class="table-scroll overflow-auto">
                <table class="data-table">
                    <thead><tr><th>When</th><th>Event</th><th>IP address</th><th>Browser</th></tr></thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach ($logins as $login)
                            <tr>
                                <td class="whitespace-nowrap">{{ $login->created_at->format('d M Y, H:i:s') }}</td>
                                <td>
                                    <x-ui.badge :tone="match ($login->event->value) { 'login' => 'green', 'failed', 'locked_out' => 'red', default => 'slate' }">
                                        {{ $login->event->label() }}
                                    </x-ui.badge>
                                </td>
                                <td class="font-mono text-xs">{{ $login->ip_address }}</td>
                                <td class="max-w-xs truncate text-xs text-slate-500" title="{{ $login->user_agent }}">{{ $login->user_agent }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </x-ui.card>

    @can('delete', $user)
        <div class="mt-6 flex justify-end">
            <x-ui.confirm-form :action="route('admin.users.destroy', $user)" method="DELETE" variant="ghost" icon="trash"
                               title="Delete user?" confirmLabel="Delete user" class="text-red-600 hover:bg-red-50 hover:text-red-700"
                               message="The account is deactivated and removed from lists. Its audit trail is kept.">
                Delete user
            </x-ui.confirm-form>
        </div>
    @endcan
</x-layouts.app>
