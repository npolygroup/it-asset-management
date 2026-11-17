{{--
    The one employee create/edit form used across the app (Employees list, employee page,
    employee lookup on handover/user forms). Included once in the app layout.
    Open with: $dispatch('open-employee-modal', { mode: 'create' | 'edit', url, prefill, source })
--}}
@php
    $config = ['floors' => config('itams.floors'), 'optionsUrl' => route('employees.form-options'), 'storeUrl' => route('employees.store')];
    $text = fn ($field, $label, $type = 'text', $max = null, $required = false, $first = false) => compact('field', 'label', 'type', 'max', 'required', 'first');
@endphp
<div x-data="employeeModal(@js($config))" @open-employee-modal.window="show($event.detail)" @keydown.escape.window="open && close()">
    {{-- Fits the viewport: header and footer stay fixed, only the fields scroll. --}}
    <div x-cloak x-show="open" class="fixed inset-0 z-[70] flex items-center justify-center p-3 sm:p-6"
         role="dialog" aria-modal="true" aria-labelledby="employee-modal-title">
        <div x-show="open" x-transition.opacity class="fixed inset-0 bg-ink-950/55 backdrop-blur-[2px]" @click="close()"></div>

        <form x-show="open" x-transition @submit.prevent="save()" novalidate
              class="relative flex max-h-[calc(100dvh-1.5rem)] w-full max-w-3xl flex-col overflow-hidden rounded-xl bg-white shadow-2xl sm:max-h-[calc(100dvh-3rem)]">
            {{-- Header (colored, fixed) --}}
            <div class="relative flex shrink-0 items-start justify-between gap-4 overflow-hidden bg-linear-to-r from-ink-900 via-brand-800 to-brand-600 px-6 py-4 text-white">
                <div class="pointer-events-none absolute inset-y-0 right-0 w-1/3 opacity-10"
                     style="background-image: repeating-linear-gradient(90deg, #fff 0 1px, transparent 1px 12px);"></div>
                <div class="relative flex items-center gap-3">
                    <span class="flex size-10 items-center justify-center rounded-full bg-white/15 text-white ring-1 ring-white/25">
                        <x-icon name="user-plus" x-show="!editing" /><x-icon name="pencil" x-show="editing" x-cloak />
                    </span>
                    <div>
                        <h2 id="employee-modal-title" class="text-base font-semibold text-white" x-text="editing ? 'Edit employee' : 'New employee'"></h2>
                        <p class="text-xs text-brand-100" x-text="editing ? (unitLocked ? 'Only users who can transfer employees may change the organization or unit.' : 'Changing the unit is recorded in the transfer history.') : (source ? 'The new employee is selected automatically after saving.' : 'Choose the organization first; units and departments follow it.')"></p>
                    </div>
                </div>
                <button type="button" @click="close()" class="relative rounded-md p-1 text-brand-100 hover:bg-white/15 hover:text-white" aria-label="Close"><x-icon name="x" /></button>
            </div>

            {{-- Body (the only scrolling part) --}}
            <div class="relative min-h-0 flex-1 overflow-y-auto overscroll-contain px-6 py-5">
                <div x-show="loading" class="absolute inset-0 z-10 flex min-h-40 items-center justify-center bg-white/80 text-sm text-slate-500"><span class="spinner"></span><span class="ml-2.5 font-medium">Loading…</span></div>
                <p x-show="errors._general" x-text="errors._general" class="mb-4 rounded-md bg-red-50 px-3 py-2 text-sm text-red-700" role="alert"></p>

                {{-- Order requested by IT & MIS: ID, name, mobile, email, department, designation, PABX, floor, joining date, unit --}}
                <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                    @foreach ([
                        $text('employee_code', 'Employee ID', 'text', 30, true, true),
                        $text('name', 'Full name', 'text', 150, true),
                        $text('mobile', 'Mobile', 'tel', 20),
                        $text('email', 'Email', 'email', 150),
                        'department',
                        $text('designation', 'Designation', 'text', 100),
                        $text('pabx', 'PABX', 'text', 20),
                        'floor',
                        $text('joining_date', 'Joining date', 'date'),
                        'organization',
                        'unit',
                    ] as $f)
                        @if ($f === 'department')
                            <div>
                                <label class="form-label" for="em_department">Department</label>
                                <select id="em_department" x-model="form.department_id" @change="onDeptChange()" class="form-control" :class="errors.department_id && 'is-invalid'">
                                    <option value="">— None —</option>
                                    <template x-for="d in departmentOptions" :key="d.id"><option :value="d.id" x-text="d.label" :selected="String(d.id) === String(form.department_id)"></option></template>
                                </select>
                                <p class="form-error" x-show="errors.department_id" x-text="errors.department_id"></p>
                            </div>
                        @elseif ($f === 'floor')
                            <div>
                                <label class="form-label" for="em_floor">Floor</label>
                                <select id="em_floor" x-model="form.floor" class="form-control" :class="errors.floor && 'is-invalid'">
                                    <option value="">— Select floor —</option>
                                    <template x-for="fl in floorOptions" :key="fl"><option :value="fl" x-text="fl" :selected="fl === form.floor"></option></template>
                                </select>
                                <p class="form-error" x-show="errors.floor" x-text="errors.floor"></p>
                            </div>
                        @elseif ($f === 'organization')
                            <div>
                                <label class="form-label" for="em_organization">Organization <span class="text-red-500" x-show="!unitLocked">*</span></label>
                                <template x-if="unitLocked">
                                    <p class="rounded-md border border-slate-200 bg-slate-50 px-3 py-2 text-sm text-slate-700" x-text="meta.organization_name"></p>
                                </template>
                                <template x-if="!unitLocked">
                                    <select id="em_organization" x-model="form.organization_id" @change="onOrgChange()" required class="form-control" :class="errors.organization_id && 'is-invalid'">
                                        <option value="">— Select organization —</option>
                                        <template x-for="o in organizationOptions" :key="o.id"><option :value="o.id" x-text="`${o.name} (${o.code})`" :selected="String(o.id) === String(form.organization_id)"></option></template>
                                    </select>
                                </template>
                                <p class="form-error" x-show="errors.organization_id" x-text="errors.organization_id"></p>
                            </div>
                        @elseif ($f === 'unit')
                            <div>
                                <label class="form-label" for="em_unit">Unit <span class="text-red-500" x-show="!unitLocked">*</span></label>
                                <template x-if="unitLocked">
                                    <p class="rounded-md border border-slate-200 bg-slate-50 px-3 py-2 text-sm text-slate-700" x-text="meta.unit_name"></p>
                                </template>
                                <template x-if="!unitLocked">
                                    <select id="em_unit" x-model="form.unit_id" @change="onUnitChange()" required class="form-control" :class="errors.unit_id && 'is-invalid'">
                                        <option value="">— Select unit —</option>
                                        <template x-for="u in unitOptions" :key="u.id"><option :value="u.id" x-text="u.label" :selected="String(u.id) === String(form.unit_id)"></option></template>
                                    </select>
                                </template>
                                <p class="form-error" x-show="errors.unit_id" x-text="errors.unit_id"></p>
                            </div>
                        @else
                            <div>
                                <label class="form-label" for="em_{{ $f['field'] }}">{{ $f['label'] }}@if ($f['required'])<span class="text-red-500"> *</span>@endif</label>
                                @if ($f['field'] === 'employee_code')
                                    <input id="em_employee_code" type="text" x-ref="first" x-model="form.employee_code" required maxlength="30" autocomplete="off"
                                           class="form-control font-mono" :class="errors.employee_code && 'is-invalid'">
                                @else
                                    <input id="em_{{ $f['field'] }}" type="{{ $f['type'] }}" x-model="form.{{ $f['field'] }}"
                                           @if ($f['max']) maxlength="{{ $f['max'] }}" @endif @if ($f['required']) required @endif
                                           @if ($f['field'] === 'name') x-ref="nameField" @endif
                                           class="form-control" :class="errors.{{ $f['field'] }} && 'is-invalid'">
                                @endif
                                <p class="form-error" x-show="errors.{{ $f['field'] }}" x-text="errors.{{ $f['field'] }}"></p>
                            </div>
                        @endif
                    @endforeach
                </div>

                {{-- Optional details --}}
                <div class="mt-5 rounded-lg border border-slate-200">
                    <button type="button" @click="more = !more" class="flex w-full items-center justify-between px-4 py-2.5 text-left text-sm font-medium text-ink-800" :aria-expanded="more">
                        More details <span class="font-normal text-slate-500">(reporting manager, working zone, IP address, end date)</span>
                        <x-icon name="chevron-down" class="size-4 text-slate-400 transition-transform" ::class="more && 'rotate-180'" />
                    </button>
                    <div x-show="more" x-collapse class="grid gap-4 border-t border-slate-100 px-4 py-4 sm:grid-cols-2">
                        <div>
                            <label class="form-label" for="em_manager">Reporting manager</label>
                            <select id="em_manager" x-model="form.reporting_manager_id" class="form-control" :class="errors.reporting_manager_id && 'is-invalid'">
                                <option value="">— None —</option>
                                <template x-for="m in options.managers.filter(m => m.id !== meta.id)" :key="m.id"><option :value="m.id" x-text="m.label" :selected="String(m.id) === String(form.reporting_manager_id)"></option></template>
                            </select>
                            <p class="form-error" x-show="errors.reporting_manager_id" x-text="errors.reporting_manager_id"></p>
                        </div>
                        @foreach ([['working_zone', 'Working place / zone', 'text', 100], ['ip_address', 'IP address', 'text', 45], ['end_date', 'End date', 'date', null]] as [$field, $label, $type, $max])
                            <div>
                                <label class="form-label" for="em_{{ $field }}">{{ $label }}</label>
                                <input id="em_{{ $field }}" type="{{ $type }}" x-model="form.{{ $field }}" @if ($max) maxlength="{{ $max }}" @endif
                                       class="form-control" :class="errors.{{ $field }} && 'is-invalid'" @if ($field === 'ip_address') placeholder="e.g. 192.168.252.53" @endif>
                                <p class="form-error" x-show="errors.{{ $field }}" x-text="errors.{{ $field }}"></p>
                            </div>
                        @endforeach
                    </div>
                </div>
            </div>

            {{-- Footer (fixed) --}}
            <div class="flex shrink-0 items-center justify-end gap-2 border-t border-slate-200 bg-[#f7f9fd] px-6 py-3.5">
                <x-ui.button variant="secondary" @click="close()" ::disabled="saving">Cancel</x-ui.button>
                <x-ui.button type="submit" icon="check" ::disabled="saving || loading">
                    <span x-text="saving ? 'Saving…' : (editing ? 'Save changes' : (source ? 'Save & select' : 'Create employee'))">Save</span>
                </x-ui.button>
            </div>
        </form>
    </div>
</div>
