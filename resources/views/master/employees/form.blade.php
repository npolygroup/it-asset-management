@php
    $editing = $employee->exists;
    $unitOrgs = $units->mapWithKeys(fn ($u) => [$u->id => $u->organization_id]);
    $deptOrgs = $departments->mapWithKeys(fn ($d) => [$d->id => $d->organization_id]);
    $multiOrg = $organizations->count() > 1;
    $orgNames = $organizations->mapWithKeys(fn ($o) => [$o->id => $o->code]);
    $deptGroups = $departments->whereIn('organization_id', $organizations->pluck('id'))->groupBy('organization_id');
    // A single organization is preselected.
    $defaultOrg = $employee->organization_id ?? ($organizations->count() === 1 ? $organizations->first()->id : null);
@endphp
<x-layouts.app :title="$editing ? 'Edit employee' : 'New employee'"
               :breadcrumbs="['Employees' => route('employees.index'), ($editing ? $employee->name : 'New employee') => null]">
    <x-ui.page-header :title="$editing ? 'Edit '.$employee->name : 'New employee'"
                      :description="$editing ? 'Changing the unit is recorded in the transfer history.' : 'Choose the organization first; units and departments follow it.'" />

    @if ($errors->any())
        <x-ui.alert type="error" title="Please fix the highlighted fields." class="mb-6" />
    @endif

    <form method="POST" action="{{ $editing ? route('employees.update', $employee) : route('employees.store') }}" class="space-y-6"
          x-data="{
              org: @js((string) old('organization_id', $defaultOrg)),
              unit: @js((string) old('unit_id', $employee->unit_id)),
              dept: @js((string) old('department_id', $employee->department_id)),
              unitOrgs: @js($unitOrgs),
              deptOrgs: @js($deptOrgs),
              init() {
                  // Unit and department must belong to the selected organization.
                  this.$watch('org', () => {
                      if (this.unit && String(this.unitOrgs[this.unit]) !== this.org) this.unit = '';
                      if (this.dept && String(this.deptOrgs[this.dept]) !== this.org) this.dept = '';
                  });
                  this.$watch('unit', () => { if (this.unit && !this.org) this.org = String(this.unitOrgs[this.unit]) });
                  this.$watch('dept', () => { if (this.dept && !this.org) this.org = String(this.deptOrgs[this.dept]) });
              },
          }">
        @csrf
        @if ($editing) @method('PUT') @endif

        <x-ui.card title="Employee">
            {{-- Order requested by IT & MIS: ID, name, mobile, email, department, designation, PABX, floor, joining date, unit --}}
            <div class="grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
                <x-ui.input name="employee_code" label="Employee ID" :value="$employee->employee_code" required maxlength="30" :autofocus="! $editing" />

                <x-ui.input name="name" label="Full name" :value="$employee->name" required maxlength="150" />
                <x-ui.input name="mobile" label="Mobile" :value="$employee->mobile" maxlength="20" inputmode="tel" />
                <x-ui.input type="email" name="email" label="Email" :value="$employee->email" maxlength="150" />

                <div>
                    <label for="f_department_id" class="form-label">Department</label>
                    <select id="f_department_id" name="department_id" x-model="dept" class="form-control @error('department_id') is-invalid @enderror">
                        <option value="">— None —</option>
                        @foreach ($deptGroups as $orgId => $group)
                            @if ($multiOrg)<optgroup label="{{ $orgNames[$orgId] ?? 'Other' }}">@endif
                            @foreach ($group as $dept)
                                <option value="{{ $dept->id }}" x-show="!org || org === '{{ $dept->organization_id }}'">{{ $dept->name }}</option>
                            @endforeach
                            @if ($multiOrg)</optgroup>@endif
                        @endforeach
                    </select>
                    @error('department_id')<p class="form-error">{{ $message }}</p>@enderror
                </div>

                <x-ui.input name="designation" label="Designation" :value="$employee->designation" maxlength="100" />
                <x-ui.input name="pabx" label="PABX" :value="$employee->pabx" maxlength="20" />
                @php
                    $floor = (string) old('floor', $employee->floor);
                    $floors = collect(config('itams.floors'))->when($floor !== '' && ! in_array($floor, config('itams.floors'), true), fn ($c) => $c->push($floor));
                @endphp
                <x-ui.select name="floor" label="Floor" :options="$floors->combine($floors)->all()" :selected="$floor" placeholder="— Select floor —" />
                <x-ui.input type="date" name="joining_date" label="Joining date" :value="$employee->joining_date?->toDateString()" max="{{ now()->toDateString() }}" />

                @if ($canChangeUnit)
                    <div>
                        <label for="f_organization_id" class="form-label">Organization <span class="text-red-500">*</span></label>
                        <select id="f_organization_id" name="organization_id" x-model="org" required class="form-control @error('organization_id') is-invalid @enderror">
                            <option value="">— Select organization —</option>
                            @foreach ($organizations as $o)
                                <option value="{{ $o->id }}">{{ $o->name }} ({{ $o->code }})</option>
                            @endforeach
                        </select>
                        @error('organization_id')<p class="form-error">{{ $message }}</p>@enderror
                    </div>

                    <div>
                        <label for="f_unit_id" class="form-label">Unit <span class="text-red-500">*</span></label>
                        <select id="f_unit_id" name="unit_id" x-model="unit" required class="form-control @error('unit_id') is-invalid @enderror">
                            <option value="">— Select unit —</option>
                            @foreach ($units as $u)
                                <option value="{{ $u->id }}" x-show="!org || org === '{{ $u->organization_id }}'">{{ $u->name }}{{ $multiOrg ? ' ('.$u->organization->code.')' : '' }}</option>
                            @endforeach
                        </select>
                        @error('unit_id')<p class="form-error">{{ $message }}</p>@enderror
                    </div>
                @else
                    {{-- No transfer permission: organization and unit are shown but cannot change. --}}
                    <input type="hidden" name="organization_id" value="{{ $employee->organization_id }}">
                    <input type="hidden" name="unit_id" value="{{ $employee->unit_id }}">
                    <div>
                        <p class="form-label">Organization</p>
                        <p class="py-2 text-sm text-slate-800">{{ $employee->unit->organization->name }}</p>
                    </div>
                    <div>
                        <p class="form-label">Unit</p>
                        <p class="py-2 text-sm text-slate-800">{{ $employee->unit->name }}</p>
                        @error('unit_id')<p class="form-error">{{ $message }}</p>@enderror
                    </div>
                @endif
            </div>
        </x-ui.card>

        <x-ui.card title="More details" description="Optional. Printed on the handover form where relevant.">
            <div class="grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
                <x-ui.select name="reporting_manager_id" label="Reporting manager" placeholder="— None —" :selected="$employee->reporting_manager_id"
                             :options="$managers->mapWithKeys(fn ($m) => [$m->id => $m->employee_code.' · '.$m->name])" />
                <x-ui.input name="working_zone" label="Working place / zone" :value="$employee->working_zone" maxlength="100" />
                <x-ui.input name="ip_address" label="IP address" :value="$employee->ip_address" maxlength="45" placeholder="e.g. 192.168.252.53" />
                <x-ui.input type="date" name="end_date" label="End date" :value="$employee->end_date?->toDateString()" hint="Contract end or last working day." />
            </div>
        </x-ui.card>

        <div class="flex justify-end gap-2">
            <x-ui.button variant="secondary" :href="$editing ? route('employees.show', $employee) : route('employees.index')">Cancel</x-ui.button>
            <x-ui.button type="submit" icon="check">{{ $editing ? 'Save changes' : 'Create employee' }}</x-ui.button>
        </div>
    </form>
</x-layouts.app>
