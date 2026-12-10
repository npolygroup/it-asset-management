@php
    $categoryMeta = $categories->mapWithKeys(fn ($c) => [$c->id => ['specs' => $c->has_specs, 'code' => $c->code]]);
    $unitOrgs = $units->mapWithKeys(fn ($u) => [$u->id => $u->organization_id]);
    $maxLines = \App\Http\Requests\Asset\BulkDeviceRequest::MAX_LINES;
@endphp
<x-layouts.app title="Bulk register devices"
               :breadcrumbs="['Devices' => route('devices.index'), 'Bulk register' => null]">
    <x-ui.page-header title="Bulk register devices"
                      description="One device is created per serial number. The details below apply to all of them; each gets its own asset ID." />

    @if ($errors->any())
        <x-ui.alert type="error" title="Please fix the highlighted fields. Nothing has been saved yet." class="mb-6" />
    @endif

    <form method="POST" enctype="multipart/form-data" action="{{ route('devices.bulk.store') }}" class="space-y-6"
          x-data="{
              category: @js((string) old('device_category_id', '')),
              unit: @js((string) old('unit_id', '')),
              serials: @js((string) old('serials', '')),
              meta: @js($categoryMeta),
              unitOrgs: @js($unitOrgs),
              max: {{ $maxLines }},
              get hasSpecs() { return this.meta[this.category]?.specs ?? false },
              get count() { return this.serials.split(/\r\n|\r|\n/).filter(l => l.trim() !== '').length },
          }">
        @csrf

        <x-ui.card title="Serial numbers" description="One device per line. Optionally add the asset tag after a comma — or paste two columns (Serial, Tag) straight from Excel.">
            <label for="f_serials" class="form-label">Serial numbers <span class="text-red-600">*</span></label>
            <textarea id="f_serials" name="serials" rows="10" x-model="serials" spellcheck="false"
                      class="form-control font-mono @error('serials') is-invalid @enderror"
                      placeholder="5CD1234XYZ&#10;5CD1234XZA, NPG-0451&#10;5CD1234XZB">{{ old('serials') }}</textarea>
            @if ($errors->has('serials'))
                <ul class="form-error mt-1 list-inside list-disc space-y-0.5">
                    @foreach ($errors->get('serials') as $message)
                        <li>{{ $message }}</li>
                    @endforeach
                </ul>
            @endif
            <p class="form-hint mt-1" :class="count > max ? 'text-red-600 font-medium' : ''">
                <span x-text="count">0</span> <span x-text="count === 1 ? 'device' : 'devices'">devices</span> will be created<span x-show="count > max" x-cloak> (max {{ $maxLines }})</span>.
            </p>
        </x-ui.card>

        <x-ui.card title="Identification">
            <div class="grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
                <x-ui.select name="device_category_id" label="Category" required placeholder="— Select category —" x-model="category"
                             :options="$categories->pluck('name', 'id')" hint="Quantity items (bags, pen drives) are added under Item stock." />
                <x-ui.input name="name" label="Device name" required maxlength="150" placeholder="e.g. Dell Latitude 5440" />
                <x-ui.select name="brand_id" label="Brand" placeholder="— Select brand —"
                             :options="$brands->mapWithKeys(fn ($b) => [$b->id => $b->name])" />
                <x-ui.input name="model" label="Model" maxlength="100" />
            </div>
        </x-ui.card>

        <x-ui.card title="Specifications" x-show="hasSpecs" x-cloak description="MAC address differs per device; add it later with Edit.">
            <div class="grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
                <x-ui.input name="processor" label="Processor" maxlength="100" placeholder="e.g. Intel Core i5-1345U" />
                <x-ui.input name="ram" label="RAM" maxlength="50" placeholder="e.g. 16 GB DDR4" />
                <x-ui.input name="storage" label="Storage" maxlength="100" placeholder="e.g. 512 GB NVMe SSD" />
                <x-ui.input name="operating_system" label="Operating system" maxlength="100" placeholder="e.g. Windows 11 Pro" />
            </div>
        </x-ui.card>

        <x-ui.card title="Purchase & warranty">
            <div class="grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
                <x-ui.select name="supplier_id" label="Supplier" placeholder="— None —" :options="$suppliers" />
                <x-ui.input name="invoice_no" label="Invoice number" maxlength="50" />
                <x-ui.input type="date" name="purchase_date" label="Purchase date" />
                <x-ui.input type="number" name="purchase_price" label="Purchase price (each)" min="0" step="0.01" />
                <x-ui.input type="date" name="warranty_start" label="Warranty start" />
                <x-ui.input type="date" name="warranty_end" label="Warranty end" />
            </div>
        </x-ui.card>

        <x-ui.card title="Location & condition">
            <div class="grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
                <x-ui.select name="unit_id" label="Unit" required placeholder="— Select unit —" x-model="unit"
                             :options="$units->mapWithKeys(fn ($u) => [$u->id => $u->name.' ('.$u->organization->code.')'])" />
                <div>
                    <label for="f_department_id" class="form-label">Department</label>
                    @php $currentDept = (string) old('department_id'); @endphp
                    <select id="f_department_id" name="department_id" class="form-control @error('department_id') is-invalid @enderror">
                        <option value="">— None —</option>
                        @foreach ($departments as $dept)
                            <option value="{{ $dept->id }}" x-show="unitOrgs[unit] === {{ $dept->organization_id }}" @selected($currentDept === (string) $dept->id)>{{ $dept->name }}</option>
                        @endforeach
                    </select>
                    @error('department_id')<p class="form-error">{{ $message }}</p>@enderror
                </div>
                <x-ui.input name="location" label="Location" maxlength="150" placeholder="e.g. IT store room, rack 2" />
                <x-ui.select name="condition" label="Condition" required :options="$conditions" :selected="$device->condition?->value" />
                <div class="sm:col-span-2">
                    <label for="f_remarks" class="form-label">Remarks</label>
                    <textarea id="f_remarks" name="remarks" rows="2" maxlength="2000" class="form-control">{{ old('remarks') }}</textarea>
                </div>
            </div>
        </x-ui.card>

        <x-ui.card title="Files" description="Attached to every device in this batch. Stored privately.">
            <div class="grid gap-5 sm:grid-cols-2">
                @foreach (['image' => ['Device photo', 'image/jpeg,image/png,image/webp', 'JPG, PNG or WebP, up to 2 MB.'], 'invoice' => ['Invoice', 'application/pdf,image/jpeg,image/png', 'PDF, JPG or PNG, up to 5 MB.']] as $field => [$fieldLabel, $accept, $hint])
                    <div>
                        <label for="f_{{ $field }}" class="form-label">{{ $fieldLabel }}</label>
                        <input id="f_{{ $field }}" type="file" name="{{ $field }}" accept="{{ $accept }}"
                               class="block w-full text-sm text-slate-600 file:mr-3 file:rounded-md file:border-0 file:bg-ink-50 file:px-3 file:py-2 file:text-sm file:font-medium file:text-ink-800 hover:file:bg-ink-100">
                        @error($field)<p class="form-error">{{ $message }}</p>@else<p class="form-hint">{{ $hint }}</p>@enderror
                    </div>
                @endforeach
            </div>
        </x-ui.card>

        <div class="flex justify-end gap-2">
            <x-ui.button variant="secondary" :href="route('devices.index')">Cancel</x-ui.button>
            <x-ui.button type="submit" icon="check" x-bind:disabled="count === 0 || count > max">
                Register <span x-text="count">0</span>&nbsp;devices
            </x-ui.button>
        </div>
    </form>
</x-layouts.app>
