@php
    $statusTone = match ($employee->status->value) { 'active' => 'green', 'on_leave' => 'amber', 'resigned', 'terminated' => 'red', default => 'slate' };
    $details = [
        'Organization' => $employee->organization->name,
        'Unit' => $employee->unit->name,
        'Department' => $employee->department?->name,
        'Designation' => $employee->designation,
        'Reporting manager' => $employee->reportingManager ? $employee->reportingManager->employee_code.' · '.$employee->reportingManager->name : null,
        'Email address' => $employee->email,
        'Phone number' => $employee->mobile,
        'PABX' => $employee->pabx,
        'Floor' => $employee->floor,
        'Working place / zone' => $employee->working_zone,
        'IP address' => $employee->ip_address,
        'Date of joining' => $employee->joining_date?->format('d M Y'),
        'End date' => $employee->end_date?->format('d M Y'),
        'Record source' => $employee->source === 'api' ? 'HR directory'.($employee->api_synced_at ? ' (synced '.$employee->api_synced_at->format('d M Y').')' : '') : 'Entered manually',
    ];
    $hasTransferErrors = $errors->hasAny(['to_unit_id', 'to_department_id', 'effective_date', 'reason']);
    $hasStatusErrors = $errors->hasAny(['status', 'end_date', 'remarks']);
@endphp
<x-layouts.app :title="$employee->name" :breadcrumbs="['Employees' => route('employees.index'), $employee->name => null]">
    <div x-data="{ transfer: @js($hasTransferErrors), status: @js($hasStatusErrors) }">
        <x-ui.page-header :title="$employee->name" :description="'Employee ID '.$employee->employee_code">
            <x-ui.badge :tone="$statusTone" class="text-xs">{{ $employee->status->label() }}</x-ui.badge>
            @if ($employee->activeAssignments->isNotEmpty())
                @can('create', App\Models\Takeover::class)
                    <x-ui.button variant="secondary" icon="arrow-down" :href="route('takeovers.create', ['employee' => $employee->id])">Record takeover</x-ui.button>
                @endcan
            @endif
            @can('changeStatus', $employee)
                <x-ui.button variant="secondary" icon="power" @click="status = true">Change status</x-ui.button>
            @endcan
            @can('transfer', $employee)
                <x-ui.button variant="secondary" icon="arrow-right-left" @click="transfer = true">Transfer</x-ui.button>
            @endcan
            @can('update', $employee)
                <x-ui.button :href="route('employees.edit', $employee)" icon="pencil"
                             @click.prevent="$dispatch('open-employee-modal', { mode: 'edit', url: '{{ route('employees.edit', $employee) }}' })">Edit</x-ui.button>
            @endcan
        </x-ui.page-header>

        @if (session('warning'))
            <x-ui.alert type="warning" class="mb-6">{{ session('warning') }}</x-ui.alert>
        @endif

        <div class="grid gap-6 lg:grid-cols-3">
            <x-ui.card title="Details" class="lg:col-span-1">
                <dl class="space-y-2.5 text-sm">
                    @foreach ($details as $label => $value)
                        <div class="flex justify-between gap-4">
                            <dt class="shrink-0 text-slate-500">{{ $label }}</dt>
                            <dd class="text-right text-slate-800">{{ $value ?: '—' }}</dd>
                        </div>
                    @endforeach
                </dl>
            </x-ui.card>

            <div class="space-y-6 lg:col-span-2">
                <x-ui.card title="Devices currently held" :padding="false" data-search-scope>
                    <x-slot:actions><x-ui.table-search class="sm:w-60" /></x-slot:actions>
                    @if ($employee->activeAssignments->isEmpty())
                        <x-ui.empty-state icon="cpu" title="No devices assigned" description="Devices handed over to this employee will appear here." />
                    @else
                        <div class="table-scroll overflow-auto">
                            <table class="data-table">
                                <thead><tr><th>Item</th><th>Asset ID</th><th>Qty</th><th>Since</th><th>Handover ref.</th></tr></thead>
                                <tbody class="divide-y divide-slate-100">
                                    @foreach ($employee->activeAssignments as $a)
                                        <tr>
                                            <td>{{ $a->device?->name ?? $a->category->name }}</td>
                                            <td class="font-mono text-xs">{{ $a->device?->asset_code ?? '—' }}</td>
                                            <td class="tabular-nums">{{ $a->quantity }}</td>
                                            <td class="text-xs">{{ $a->assigned_at->format('d M Y') }}</td>
                                            <td class="font-mono text-xs">{{ $a->handover->reference_no }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                </x-ui.card>

                <x-ui.card title="Transfer history" :padding="false">
                    @if ($employee->transfers->isEmpty())
                        <x-ui.empty-state icon="arrow-right-left" title="No transfers recorded" />
                    @else
                        <ul class="divide-y divide-slate-100">
                            @foreach ($employee->transfers as $t)
                                <li class="flex flex-wrap items-center justify-between gap-2 px-5 py-3 text-sm">
                                    <span>{{ $t->fromUnit->name }} <x-icon name="chevron-right" class="inline size-3.5 text-slate-400" /> <span class="font-semibold">{{ $t->toUnit->name }}</span>
                                        @if ($t->reason)<span class="block text-xs text-slate-500">{{ $t->reason }}</span>@endif
                                    </span>
                                    <span class="text-xs text-slate-500">{{ $t->effective_date->format('d M Y') }}</span>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </x-ui.card>
            </div>
        </div>

        {{-- Transfer modal --}}
        @can('transfer', $employee)
            <div x-cloak x-show="transfer" class="fixed inset-0 z-50 flex items-center justify-center p-4" role="dialog" aria-modal="true" @keydown.escape.window="transfer = false">
                <div class="absolute inset-0 bg-slate-900/50" @click="transfer = false"></div>
                <form method="POST" action="{{ route('employees.transfer', $employee) }}" class="relative w-full max-w-lg rounded-lg bg-white shadow-xl"
                      x-data="{ unit: @js((string) old('to_unit_id', '')), units: @js($units->mapWithKeys(fn ($u) => [$u->id => $u->organization_id])) }">
                    @csrf
                    <div class="border-b border-slate-200 px-6 py-4">
                        <h3 class="text-base font-semibold text-slate-900">Transfer employee</h3>
                        <p class="text-xs text-slate-500">Currently in {{ $employee->unit->name }}{{ $employee->department ? ' · '.$employee->department->name : '' }}. Devices must be taken over before moving to another unit.</p>
                    </div>
                    <div class="space-y-4 px-6 py-5">
                        <x-ui.select name="to_unit_id" label="New unit" required placeholder="— Select unit —" x-model="unit"
                                     :options="$units->mapWithKeys(fn ($u) => [$u->id => $u->name.' · '.$u->organization->code])" />
                        <div>
                            <label class="form-label" for="to_department_id">New department</label>
                            <select id="to_department_id" name="to_department_id" class="form-control">
                                <option value="">— None —</option>
                                @foreach ($departments as $dept)
                                    <option value="{{ $dept->id }}" x-show="units[unit] === {{ $dept->organization_id }}" @selected((string) old('to_department_id') === (string) $dept->id)>{{ $dept->name }}</option>
                                @endforeach
                            </select>
                            @error('to_department_id')<p class="form-error">{{ $message }}</p>@enderror
                        </div>
                        <x-ui.input type="date" name="effective_date" label="Effective date" required :value="now()->toDateString()" />
                        <x-ui.input name="reason" label="Reason" maxlength="255" />
                    </div>
                    <div class="flex justify-end gap-2 border-t border-slate-200 px-6 py-4">
                        <x-ui.button variant="secondary" @click="transfer = false">Cancel</x-ui.button>
                        <x-ui.button type="submit" icon="arrow-right-left">Transfer</x-ui.button>
                    </div>
                </form>
            </div>
        @endcan

        {{-- Status modal --}}
        @can('changeStatus', $employee)
            <div x-cloak x-show="status" class="fixed inset-0 z-50 flex items-center justify-center p-4" role="dialog" aria-modal="true" @keydown.escape.window="status = false">
                <div class="absolute inset-0 bg-slate-900/50" @click="status = false"></div>
                <form method="POST" action="{{ route('employees.status', $employee) }}" class="relative w-full max-w-lg rounded-lg bg-white shadow-xl"
                      x-data="{ s: @js(old('status', $employee->status->value)) }">
                    @csrf
                    @method('PATCH')
                    <div class="border-b border-slate-200 px-6 py-4">
                        <h3 class="text-base font-semibold text-slate-900">Change employee status</h3>
                        <p class="text-xs text-slate-500">Resigned or terminated employees should return their devices through a takeover.</p>
                    </div>
                    <div class="space-y-4 px-6 py-5">
                        <x-ui.select name="status" label="Status" required :options="$statuses" :selected="$employee->status->value" x-model="s" />
                        <div x-show="s === 'resigned' || s === 'terminated'">
                            <x-ui.input type="date" name="end_date" label="Last working day" :value="$employee->end_date?->toDateString() ?? now()->toDateString()" />
                        </div>
                        <x-ui.input name="remarks" label="Remarks" maxlength="255" />
                        @if ($employee->activeAssignments->isNotEmpty())
                            <x-ui.alert type="warning">This employee holds {{ $employee->activeAssignments->count() }} item(s).</x-ui.alert>
                        @endif
                    </div>
                    <div class="flex justify-end gap-2 border-t border-slate-200 px-6 py-4">
                        <x-ui.button variant="secondary" @click="status = false">Cancel</x-ui.button>
                        <x-ui.button type="submit" icon="check">Save status</x-ui.button>
                    </div>
                </form>
            </div>
        @endcan
    </div>
</x-layouts.app>
