@props(['name' => 'employee_id', 'label' => 'Employee ID', 'selected' => null, 'required' => false, 'allowCreate' => true, 'scope' => null])
{{--
    Employee picker with directory lookup. "Create New Employee" opens the global
    employee modal (components/employee-modal); the saved employee is selected here.
    Submits the chosen employee's id in a hidden input named $name.
    Parent forms can listen for the `employee-selected` event.
--}}
@php
    $user = auth()->user();
    $service = app(\App\Services\Employee\EmployeeService::class);
    $oldId = old($name);
    if ($oldId && (! $selected || (int) $oldId !== $selected->id)) {
        $selected = \App\Models\Employee::find($oldId); // scoped: out-of-scope ids resolve to null
    }
    $config = [
        'lookupUrl' => route('employees.lookup'),
        'initial' => $selected ? $service->present($selected) : null,
        'canCreate' => $allowCreate && $user->can('create', \App\Models\Employee::class),
    ];
    $errorKey = $name;
@endphp
<div x-data="employeeLookup(@js($config))" @employee-saved.window="onSaved($event.detail)" @lookup-set.window="$event.detail.scope === @js($scope) && preset($event.detail.employee)" {{ $attributes->merge(['class' => 'space-y-3']) }}>
    <input type="hidden" name="{{ $name }}" :value="employee?.id ?? ''">

    {{-- Search box --}}
    <div x-show="state !== 'found'">
        <label for="lookup_{{ $name }}" class="form-label">{{ $label }}@if($required)<span class="text-red-500"> *</span>@endif</label>
        <div class="flex gap-2">
            <div class="relative flex-1">
                <x-icon name="search" class="pointer-events-none absolute top-2.5 left-3 size-4 text-slate-400" />
                <input id="lookup_{{ $name }}" x-ref="code" x-model="code" type="text" maxlength="30" autocomplete="off"
                       placeholder="Type Employee ID and press Enter" @keydown.enter.prevent="search()"
                       class="form-control pl-9 @error($errorKey) is-invalid @enderror">
            </div>
            <x-ui.button variant="secondary" @click="search()" ::disabled="state === 'loading'">
                <span x-show="state !== 'loading'">Search</span>
                <span x-cloak x-show="state === 'loading'" class="inline-flex items-center gap-2"><span class="spinner !size-3.5 !border-2"></span>Searching…</span>
            </x-ui.button>
        </div>
        @error($errorKey)<p class="form-error">{{ $message }}</p>@enderror
    </div>

    {{-- Results --}}
    <div x-cloak x-show="state === 'not_found' || state === 'unavailable'"
         class="flex flex-wrap items-center justify-between gap-3 rounded-lg border px-4 py-3 text-sm"
         :class="state === 'unavailable' ? 'border-amber-200 bg-amber-50 text-amber-900' : 'border-slate-200 bg-slate-50 text-slate-700'">
        <span class="flex items-center gap-2">
            <x-icon name="alert" class="size-4 shrink-0" />
            <span x-text="state === 'not_found' ? 'Employee Not Found' : message"></span>
            <span x-show="state === 'not_found' && !canCreate" class="text-slate-500" x-text="'— ' + message"></span>
        </span>
        <x-ui.button size="sm" icon="user-plus" x-show="canCreate" @click="openCreate()">Create New Employee</x-ui.button>
    </div>

    <div x-cloak x-show="state === 'prefill'" class="flex flex-wrap items-center justify-between gap-3 rounded-lg border border-brand-200 bg-brand-50 px-4 py-3 text-sm text-brand-900">
        <span x-text="message"></span>
        <x-ui.button size="sm" variant="secondary" @click="openCreate()">Review details</x-ui.button>
    </div>

    <p x-cloak x-show="state === 'forbidden' || state === 'error'" class="flex items-center gap-2 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800" role="alert">
        <x-icon name="lock" class="size-4 shrink-0" /><span x-text="message"></span>
    </p>

    {{-- Selected employee card (mirrors the paper form header) --}}
    <div x-cloak x-show="state === 'found' && employee" class="rounded-lg border border-emerald-200 bg-white">
        <div class="flex items-start justify-between gap-3 border-b border-emerald-100 bg-emerald-50/60 px-4 py-3">
            <div class="flex items-center gap-3">
                <span class="flex size-9 items-center justify-center rounded-full bg-emerald-100 text-emerald-700"><x-icon name="check" class="size-4" /></span>
                <div>
                    <p class="font-semibold text-slate-900"><span x-text="employee?.name"></span> <span class="font-mono text-xs font-normal text-slate-500" x-text="'#' + employee?.employee_code"></span></p>
                    <p class="text-xs text-slate-600" x-text="[employee?.designation, employee?.department].filter(Boolean).join(' · ')"></p>
                </div>
            </div>
            <x-ui.button size="sm" variant="ghost" @click="reset()">Change</x-ui.button>
        </div>
        <dl class="grid grid-cols-2 gap-x-6 gap-y-2 px-4 py-3 text-xs sm:grid-cols-4">
            <template x-for="[label, key] in [['Unit','unit'],['Email','email'],['Phone','mobile'],['PABX','pabx'],['Floor','floor'],['IP address','ip_address'],['Joined','joining_date'],['Status','status_label']]">
                <div class="min-w-0"><dt class="text-slate-500" x-text="label"></dt><dd class="truncate font-medium text-slate-800" x-text="employee?.[key] || '—'"></dd></div>
            </template>
        </dl>
        <p x-show="employee && employee.status !== 'active'" class="border-t border-amber-100 bg-amber-50 px-4 py-2 text-xs text-amber-800">
            This employee is not active (<span x-text="employee?.status_label"></span>).
        </p>
    </div>

</div>
