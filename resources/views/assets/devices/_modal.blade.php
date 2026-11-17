{{--
    Device register / edit modal. Include once on a page and pass $modal (DeviceController::modalOptions).
    Open with: $dispatch('open-device-modal', { mode: 'create' })  or  { mode: 'edit', url: route('devices.edit', $d) }
--}}
@if ($modal)
@php
    $config = [
        'storeUrl' => route('devices.store'),
        'categories' => $modal['categories']->map(fn ($c) => ['id' => $c->id, 'has_specs' => $c->has_specs])->values(),
        'unitOrgs' => $modal['units']->mapWithKeys(fn ($u) => [$u->id => $u->organization_id]),
    ];
    $field = fn ($name) => "errors.{$name} && 'is-invalid'";
@endphp
<div x-data="deviceModal(@js($config))" @open-device-modal.window="show($event.detail)">
    <x-ui.dialog size="max-w-4xl" icon="cpu" labelledby="device-modal-title">
        <x-slot:title><span x-text="editing ? 'Edit ' + (meta.asset_code ?? 'device') : 'Register device'"></span></x-slot:title>
        <x-slot:subtitle><span x-text="editing ? (meta.category ?? '') + (meta.status ? ', ' + meta.status : '') : 'The asset ID is created automatically from the organization and category codes.'"></span></x-slot:subtitle>

        <form id="device-modal-form" x-ref="form" @submit.prevent="save()" enctype="multipart/form-data" novalidate class="space-y-6 px-6 py-5">
            <div x-show="loading" class="absolute inset-0 z-10 flex items-center justify-center bg-white/80 text-sm text-slate-500"><span class="spinner"></span><span class="ml-2.5 font-medium">Loading…</span></div>
            <template x-if="errorList.length">
                <div class="rounded-md border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800" role="alert">
                    <p class="font-semibold">Please fix the following:</p>
                    <ul class="mt-1 list-disc pl-5"><template x-for="e in errorList"><li x-text="e"></li></template></ul>
                </div>
            </template>

            <section>
                <h3 class="mb-3 text-[13px] font-semibold text-ink-700">Identification</h3>
                <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                    <div>
                        <label class="form-label" for="dm_category">Category <span class="text-red-500" x-show="!editing">*</span></label>
                        <template x-if="editing"><p class="rounded-md border border-slate-200 bg-slate-50 px-3 py-2 text-sm" x-text="meta.category"></p></template>
                        <template x-if="!editing">
                            <select id="dm_category" name="device_category_id" x-ref="first" x-model="form.device_category_id" class="form-control" :class="{{ $field('device_category_id') }}">
                                <option value="">— Select category —</option>
                                @foreach ($modal['categories'] as $c)<option value="{{ $c->id }}">{{ $c->name }}</option>@endforeach
                            </select>
                        </template>
                    </div>
                    <div>
                        <label class="form-label" for="dm_brand">Brand</label>
                        <select id="dm_brand" name="brand_id" x-model="form.brand_id" class="form-control" :class="{{ $field('brand_id') }}">
                            <option value="">— Select brand —</option>
                            @foreach ($modal['brands'] as $b)
                                {{-- Inactive brands only appear when editing a device that already uses one. --}}
                                <option value="{{ $b->id }}" @unless ($b->is_active) x-show="String(form.brand_id) === '{{ $b->id }}'" @endunless>{{ $b->name }}@unless ($b->is_active) (inactive)@endunless</option>
                            @endforeach
                        </select>
                    </div>
                    @foreach ([['name', 'Device name', 150, 'e.g. Dell Latitude 5440'], ['model', 'Model', 100, ''], ['serial_number', 'Serial number', 100, 'Must be unique'], ['asset_tag', 'Asset tag', 50, 'Sticker number, if any']] as [$f, $label, $max, $ph])
                        <div>
                            <label class="form-label" for="dm_{{ $f }}">{{ $label }}@if ($f === 'name')<span class="text-red-500"> *</span>@endif</label>
                            <input id="dm_{{ $f }}" name="{{ $f }}" x-model="form.{{ $f }}" maxlength="{{ $max }}" placeholder="{{ $ph }}" class="form-control" :class="{{ $field($f) }}">
                        </div>
                    @endforeach
                </div>
            </section>

            <section x-show="hasSpecs" x-cloak>
                <h3 class="mb-3 text-[13px] font-semibold text-ink-700">Specifications</h3>
                <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                    @foreach ([['processor', 'Processor', 100, 'Intel Core i5-1345U'], ['ram', 'RAM', 50, '16 GB'], ['storage', 'Storage', 100, '512 GB SSD'], ['operating_system', 'Operating system', 100, 'Windows 11 Pro'], ['mac_address', 'MAC address', 17, 'AA:BB:CC:DD:EE:FF']] as [$f, $label, $max, $ph])
                        <div>
                            <label class="form-label" for="dm_{{ $f }}">{{ $label }}</label>
                            <input id="dm_{{ $f }}" name="{{ $f }}" x-model="form.{{ $f }}" maxlength="{{ $max }}" placeholder="{{ $ph }}" class="form-control" :class="{{ $field($f) }}">
                        </div>
                    @endforeach
                </div>
            </section>

            <section>
                <h3 class="mb-3 text-[13px] font-semibold text-ink-700">Purchase & warranty</h3>
                <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                    <div>
                        <label class="form-label" for="dm_supplier">Supplier</label>
                        <select id="dm_supplier" name="supplier_id" x-model="form.supplier_id" class="form-control" :class="{{ $field('supplier_id') }}">
                            <option value="">— None —</option>
                            @foreach ($modal['suppliers'] as $id => $name)<option value="{{ $id }}">{{ $name }}</option>@endforeach
                        </select>
                    </div>
                    <div>
                        <label class="form-label" for="dm_invoice_no">Invoice number</label>
                        <input id="dm_invoice_no" name="invoice_no" x-model="form.invoice_no" maxlength="50" class="form-control" :class="{{ $field('invoice_no') }}">
                    </div>
                    @foreach ([['purchase_date', 'Purchase date', 'date'], ['purchase_price', 'Purchase price', 'number'], ['warranty_start', 'Warranty start', 'date'], ['warranty_end', 'Warranty end', 'date']] as [$f, $label, $type])
                        <div>
                            <label class="form-label" for="dm_{{ $f }}">{{ $label }}</label>
                            <input id="dm_{{ $f }}" type="{{ $type }}" name="{{ $f }}" x-model="form.{{ $f }}" @if ($type === 'number') min="0" step="0.01" @endif class="form-control" :class="{{ $field($f) }}">
                        </div>
                    @endforeach
                </div>
            </section>

            <section>
                <h3 class="mb-3 text-[13px] font-semibold text-ink-700">Location & condition</h3>
                <p x-show="unitLocked" class="mb-3 rounded-md bg-brand-50 px-3 py-2 text-xs text-brand-900">
                    This device is <span x-text="(meta.status ?? '').toLowerCase()"></span>, so its unit cannot change until it is returned.
                </p>
                <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                    <div>
                        <label class="form-label" for="dm_unit">Unit <span class="text-red-500">*</span></label>
                        <select id="dm_unit" name="unit_id" x-model="form.unit_id" :disabled="unitLocked" class="form-control" :class="{{ $field('unit_id') }}"
                                @change="if (form.department_id) form.department_id = ''">
                            <option value="">— Select unit —</option>
                            @foreach ($modal['units'] as $u)<option value="{{ $u->id }}">{{ $u->name }} ({{ $u->organization->code }})</option>@endforeach
                        </select>
                        {{-- Disabled selects aren't submitted: send the current unit so validation passes. --}}
                        <input type="hidden" name="unit_id" :value="form.unit_id" :disabled="!unitLocked">
                    </div>
                    <div>
                        <label class="form-label" for="dm_department">Department</label>
                        <select id="dm_department" name="department_id" x-model="form.department_id" class="form-control" :class="{{ $field('department_id') }}">
                            <option value="">— None —</option>
                            @foreach ($modal['departments'] as $d)
                                <option value="{{ $d->id }}" x-show="!form.unit_id || unitOrgs[form.unit_id] === {{ $d->organization_id }}">{{ $d->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="form-label" for="dm_location">Location</label>
                        <input id="dm_location" name="location" x-model="form.location" maxlength="150" placeholder="e.g. IT store room" class="form-control" :class="{{ $field('location') }}">
                    </div>
                    <div>
                        <label class="form-label" for="dm_condition">Condition <span class="text-red-500">*</span></label>
                        <select id="dm_condition" name="condition" x-model="form.condition" class="form-control" :class="{{ $field('condition') }}">
                            @foreach ($modal['conditions'] as $value => $label)<option value="{{ $value }}">{{ $label }}</option>@endforeach
                        </select>
                    </div>
                    <div class="sm:col-span-2">
                        <label class="form-label" for="dm_remarks">Remarks</label>
                        <input id="dm_remarks" name="remarks" x-model="form.remarks" maxlength="2000" class="form-control" :class="{{ $field('remarks') }}">
                    </div>
                </div>
            </section>

            <section>
                <h3 class="mb-3 text-[13px] font-semibold text-ink-700">Files <span class="font-normal text-slate-500">(stored privately)</span></h3>
                <div class="grid gap-4 sm:grid-cols-2">
                    @foreach (['image' => ['Device photo', 'image/jpeg,image/png,image/webp', 'JPG, PNG or WebP, up to 2 MB.'], 'invoice' => ['Invoice', 'application/pdf,image/jpeg,image/png', 'PDF, JPG or PNG, up to 5 MB.']] as $f => [$label, $accept, $hint])
                        <div>
                            <label class="form-label" for="dm_{{ $f }}">{{ $label }} <span class="font-normal text-slate-400" x-show="editing">(adds a new file)</span></label>
                            <input id="dm_{{ $f }}" x-ref="{{ $f }}" type="file" name="{{ $f }}" accept="{{ $accept }}"
                                   class="block w-full text-sm text-slate-600 file:mr-3 file:rounded-md file:border-0 file:bg-ink-50 file:px-3 file:py-2 file:text-sm file:font-medium file:text-ink-800 hover:file:bg-ink-100">
                            <p class="form-error" x-show="errors.{{ $f }}" x-text="errors.{{ $f }}"></p>
                            <p class="form-hint" x-show="!errors.{{ $f }}">{{ $hint }}</p>
                        </div>
                    @endforeach
                </div>
            </section>
        </form>

        <x-slot:footer>
            <x-ui.button variant="secondary" @click="close()" ::disabled="saving">Cancel</x-ui.button>
            <x-ui.button type="submit" form="device-modal-form" icon="check" ::disabled="saving || loading">
                <span x-text="saving ? 'Saving…' : (editing ? 'Save changes' : 'Register device')">Save</span>
            </x-ui.button>
        </x-slot:footer>
    </x-ui.dialog>
</div>
@endif
