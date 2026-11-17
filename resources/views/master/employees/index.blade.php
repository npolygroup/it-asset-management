@php
    $statusTone = fn ($s) => match ($s->value) { 'active' => 'green', 'on_leave' => 'amber', 'resigned', 'terminated' => 'red', default => 'slate' };
    $canCreate = auth()->user()->can('create', App\Models\Employee::class);
    // Opens the global employee modal; the href stays as a no-JavaScript fallback.
    $openCreate = "\$dispatch('open-employee-modal', { mode: 'create' })";
@endphp
<x-layouts.app title="Employees" :breadcrumbs="['Master Data' => null, 'Employees' => null]">
    <x-ui.page-header title="Employees" description="Employees in the units you can access.">
        @if ($canCreate)
            <x-ui.button :href="route('employees.create')" icon="plus" @click.prevent="{{ $openCreate }}">New employee</x-ui.button>
        @endif
    </x-ui.page-header>

    <x-ui.table :paginator="$employees">
        <x-slot:toolbar>
            <form method="GET" class="grid gap-3 sm:grid-cols-2 lg:grid-cols-[2fr_1fr_1fr_1fr_auto]">
                <input type="hidden" name="per_page" value="{{ request('per_page') }}" @disabled(! request('per_page'))>
                <div class="relative">
                    <x-icon name="search" class="pointer-events-none absolute top-2.5 left-3 size-4 text-slate-400" />
                    <input type="search" name="search" value="{{ $filters['search'] ?? '' }}" maxlength="100"
                           placeholder="Employee ID, name or email" class="form-control pl-9" aria-label="Search employees">
                </div>
                <x-ui.select name="unit" :options="$units" :selected="$filters['unit'] ?? null" placeholder="All units" aria-label="Unit" />
                <x-ui.select name="department" :options="$departments" :selected="$filters['department'] ?? null" placeholder="All departments" aria-label="Department" />
                <x-ui.select name="status" :options="App\Enums\EmployeeStatus::options()" :selected="$filters['status'] ?? null" placeholder="Any status" aria-label="Status" />
                <div class="flex gap-2">
                    <x-ui.button type="submit" variant="secondary" icon="filter">Filter</x-ui.button>
                    @if (array_filter($filters))
                        <x-ui.button variant="ghost" :href="route('employees.index')">Reset</x-ui.button>
                    @endif
                </div>
            </form>
        </x-slot:toolbar>

        <thead>
            <tr>
                <th>Employee</th><th>Employee ID</th><th>Unit / department</th><th>Contact</th>
                <th class="text-right">Devices held</th><th>Status</th><th class="w-20 text-center">Action</th>
            </tr>
        </thead>
        <tbody class="divide-y divide-slate-100">
            @forelse ($employees as $employee)
                @php $initials = collect(explode(' ', $employee->name))->map(fn ($p) => mb_substr($p, 0, 1))->take(2)->implode(''); @endphp
                <tr>
                    <td>
                        <div class="flex items-center gap-3">
                            <span class="flex size-9 shrink-0 items-center justify-center rounded-full bg-brand-50 text-xs font-bold text-brand-700 ring-1 ring-brand-100">{{ $initials }}</span>
                            <div class="min-w-0">
                                <a href="{{ route('employees.show', $employee) }}" class="font-semibold text-ink-900 hover:text-brand-700">{{ $employee->name }}</a>
                                <p class="truncate text-xs text-slate-500">{{ $employee->designation ?: '—' }}</p>
                            </div>
                        </div>
                    </td>
                    <td><a href="{{ route('employees.show', $employee) }}" class="font-mono text-[13px] font-semibold text-brand-700 hover:underline">{{ $employee->employee_code }}</a></td>
                    <td class="text-[13px]">
                        <span class="block text-slate-800">{{ $employee->unit->name }}</span>
                        <span class="text-xs text-slate-500">{{ $employee->department?->name ?? 'No department' }}</span>
                    </td>
                    <td class="text-xs text-slate-600">
                        <span class="block">{{ $employee->mobile ?: '—' }}@if ($employee->pabx)<span class="text-slate-400">, PABX {{ $employee->pabx }}</span>@endif</span>
                        <span class="block truncate">{{ $employee->email }}</span>
                    </td>
                    <td class="text-right">
                        @if ($employee->active_assignments_count)
                            <x-ui.badge tone="brand">{{ $employee->active_assignments_count }}</x-ui.badge>
                        @else
                            <span class="text-slate-400 num">0</span>
                        @endif
                    </td>
                    <td><x-ui.badge :tone="$statusTone($employee->status)">{{ $employee->status->label() }}</x-ui.badge></td>
                    <td class="text-center">
                        <x-ui.row-actions :label="'Actions for '.$employee->name">
                            <x-ui.menu-item :href="route('employees.show', $employee)" icon="eye">View</x-ui.menu-item>
                            @can('update', $employee)
                                <x-ui.menu-item :href="route('employees.edit', $employee)" icon="pencil"
                                                @click.prevent="$dispatch('open-employee-modal', { mode: 'edit', url: '{{ route('employees.edit', $employee) }}' })">Edit</x-ui.menu-item>
                            @endcan
                            @if ($employee->active_assignments_count && auth()->user()->can('create', App\Models\Takeover::class))
                                <div class="my-1 border-t border-slate-100"></div>
                                <x-ui.menu-item :href="route('takeovers.index', ['open' => 'create', 'employee' => $employee->id])" icon="arrow-down">Record takeover</x-ui.menu-item>
                            @endif
                        </x-ui.row-actions>
                    </td>
                </tr>
            @empty
                <tr><td colspan="7">
                    <x-ui.empty-state icon="id-card" title="No employees found" description="Try another search, or add a new employee.">
                        @if ($canCreate)
                            <x-ui.button :href="route('employees.create')" icon="plus" size="sm" @click.prevent="{{ $openCreate }}">New employee</x-ui.button>
                        @endif
                    </x-ui.empty-state>
                </td></tr>
            @endforelse
        </tbody>
    </x-ui.table>
</x-layouts.app>
