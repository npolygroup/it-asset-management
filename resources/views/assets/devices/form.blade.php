@php
    $editing = $device->exists;
    $categoryMeta = $categories->mapWithKeys(fn ($c) => [$c->id => ['specs' => $c->has_specs, 'code' => $c->code]]);
    $unitOrgs = $units->mapWithKeys(fn ($u) => [$u->id => $u->organization_id]);
@endphp
<x-layouts.app :title="$editing ? 'Edit device' : 'Register device'"
               :breadcrumbs="['Devices' => route('devices.index'), ($editing ? $device->asset_code : 'Register') => null]">
    <x-ui.page-header :title="$editing ? 'Edit '.$device->asset_code : 'Register device'"
                      :description="$editing ? $device->name : 'The asset ID is created automatically from the organization and category codes.'" />

    @if ($errors->any())
        <x-ui.alert type="error" title="Please fix the highlighted fields." class="mb-6" />
    @endif

    <form method="POST" enctype="multipart/form-data" action="{{ $editing ? route('devices.update', $device) : route('devices.store') }}" class="space-y-6"
          x-data="{
              category: @js((string) old('device_category_id', $device->device_category_id)),
              unit: @js((string) old('unit_id', $device->unit_id)),
              meta: @js($categoryMeta),
              unitOrgs: @js($unitOrgs),
              get hasSpecs() { return this.meta[this.category]?.specs ?? false },
          }">
        @csrf
        @if ($editing) @method('PUT') @endif

        <x-ui.card title="Identification">
            <div class="grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
                @if ($editing)
                    <div>
                        <p class="form-label">Category</p>
                        <p class="py-2 text-sm text-slate-800">{{ $device->category->name }}</p>
                    </div>
                @else
                    <x-ui.select name="device_category_id" label="Category" required placeholder="— Select category —" x-model="category"
                                 :options="$categories->pluck('name', 'id')" hint="Quantity items (bags, pen drives) are added under Item stock." />
                @endif
                <x-ui.input name="name" label="Device name" :value="$device->name" required maxlength="150" placeholder="e.g. Dell Latitude 5440" />
                <x-ui.select name="brand_id" label="Brand" placeholder="— Select brand —" :selected="$device->brand_id"
                             :options="$brands->mapWithKeys(fn ($b) => [$b->id => $b->name.($b->is_active ? '' : ' (inactive)')])" />
                <x-ui.input name="model" label="Model" :value="$device->model" maxlength="100" />
                <x-ui.input name="serial_number" label="Serial number" :value="$device->serial_number" maxlength="100" hint="Must be unique." />
                <x-ui.input name="asset_tag" label="Asset tag" :value="$device->asset_tag" maxlength="50" hint="Physical sticker number, if any." />
            </div>
        </x-ui.card>

        <x-ui.card title="Specifications" x-show="hasSpecs" x-cloak>
            <div class="grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
                <x-ui.input name="processor" label="Processor" :value="$device->processor" maxlength="100" placeholder="e.g. Intel Core i5-1345U" />
                <x-ui.input name="ram" label="RAM" :value="$device->ram" maxlength="50" placeholder="e.g. 16 GB DDR4" />
                <x-ui.input name="storage" label="Storage" :value="$device->storage" maxlength="100" placeholder="e.g. 512 GB NVMe SSD" />
                <x-ui.input name="operating_system" label="Operating system" :value="$device->operating_system" maxlength="100" placeholder="e.g. Windows 11 Pro" />
                <x-ui.input name="mac_address" label="MAC address" :value="$device->mac_address" maxlength="17" placeholder="AA:BB:CC:DD:EE:FF" />
            </div>
        </x-ui.card>

        <x-ui.card title="Purchase & warranty">
            <div class="grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
                <x-ui.select name="supplier_id" label="Supplier" placeholder="— None —" :options="$suppliers" :selected="$device->supplier_id" />
                <x-ui.input name="invoice_no" label="Invoice number" :value="$device->invoice_no" maxlength="50" />
                <x-ui.input type="date" name="purchase_date" label="Purchase date" :value="$device->purchase_date?->toDateString()" />
                <x-ui.input type="number" name="purchase_price" label="Purchase price" :value="$device->purchase_price" min="0" step="0.01" />
                <x-ui.input type="date" name="warranty_start" label="Warranty start" :value="$device->warranty_start?->toDateString()" />
                <x-ui.input type="date" name="warranty_end" label="Warranty end" :value="$device->warranty_end?->toDateString()" />
            </div>
        </x-ui.card>

        <x-ui.card title="Location & condition">
            @if ($editing && ! $device->status->allowsRelocation())
                <x-ui.alert type="info" class="mb-5">This device is {{ strtolower($device->status->label()) }}, so its unit cannot change until it is returned.</x-ui.alert>
            @endif
            <div class="grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
                <x-ui.select name="unit_id" label="Unit" required placeholder="— Select unit —" x-model="unit"
                             :options="$units->mapWithKeys(fn ($u) => [$u->id => $u->name.' ('.$u->organization->code.')'])"
                             :disabled="$editing && ! $device->status->allowsRelocation()" />
                @if ($editing && ! $device->status->allowsRelocation())<input type="hidden" name="unit_id" value="{{ $device->unit_id }}">@endif
                <div>
                    <label for="f_department_id" class="form-label">Department</label>
                    @php $currentDept = (string) old('department_id', $device->department_id); @endphp
                    <select id="f_department_id" name="department_id" class="form-control @error('department_id') is-invalid @enderror">
                        <option value="">— None —</option>
                        @foreach ($departments as $dept)
                            <option value="{{ $dept->id }}" x-show="unitOrgs[unit] === {{ $dept->organization_id }}" @selected($currentDept === (string) $dept->id)>{{ $dept->name }}</option>
                        @endforeach
                    </select>
                    @error('department_id')<p class="form-error">{{ $message }}</p>@enderror
                </div>
                <x-ui.input name="location" label="Location" :value="$device->location" maxlength="150" placeholder="e.g. IT store room, rack 2" />
                <x-ui.select name="condition" label="Condition" required :options="$conditions" :selected="$device->condition?->value" />
                <div class="sm:col-span-2">
                    <label for="f_remarks" class="form-label">Remarks</label>
                    <textarea id="f_remarks" name="remarks" rows="2" maxlength="2000" class="form-control">{{ old('remarks', $device->remarks) }}</textarea>
                </div>
            </div>
        </x-ui.card>

        <x-ui.card title="Files" description="Stored privately; only users who can see this device can open them.">
            <div class="grid gap-5 sm:grid-cols-2">
                @foreach (['image' => ['Device photo', 'image/jpeg,image/png,image/webp', 'JPG, PNG or WebP, up to 2 MB.'], 'invoice' => ['Invoice', 'application/pdf,image/jpeg,image/png', 'PDF, JPG or PNG, up to 5 MB.']] as $field => [$fieldLabel, $accept, $hint])
                    <div>
                        <label for="f_{{ $field }}" class="form-label">{{ $fieldLabel }}{{ $editing ? ' (adds a new file)' : '' }}</label>
                        <input id="f_{{ $field }}" type="file" name="{{ $field }}" accept="{{ $accept }}"
                               class="block w-full text-sm text-slate-600 file:mr-3 file:rounded-md file:border-0 file:bg-ink-50 file:px-3 file:py-2 file:text-sm file:font-medium file:text-ink-800 hover:file:bg-ink-100">
                        @error($field)<p class="form-error">{{ $message }}</p>@else<p class="form-hint">{{ $hint }}</p>@enderror
                    </div>
                @endforeach
            </div>
        </x-ui.card>

        <div class="flex justify-end gap-2">
            <x-ui.button variant="secondary" :href="$editing ? route('devices.show', $device) : route('devices.index')">Cancel</x-ui.button>
            <x-ui.button type="submit" icon="check">{{ $editing ? 'Save changes' : 'Register device' }}</x-ui.button>
        </div>
    </form>
</x-layouts.app>
